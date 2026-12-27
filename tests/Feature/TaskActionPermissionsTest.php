<?php

use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\CrmOpportunity;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\InternalChatAccess;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['author', 'recipient', 'participant', 'other'] as $name) {
        $this->$name = User::factory()->create(['name' => ucfirst($name).' Test']);
        $this->$name->assignRole(Role::findOrCreate('task_actions_employee'));
        $this->$name->givePermissionTo(['crm.view', 'crm.tasks.own.manage', 'projects.view', 'projects.schedule.view', 'audits.view']);
    }
    $this->other->givePermissionTo(['crm.tasks.team.manage', 'board.team.view']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Spójne zadania', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['number' => 'ACTION/P', 'name' => 'Projekt akcji', 'company_id' => $this->company->id, 'manager_id' => $this->author->id, 'status' => 'active']);
    $this->audit = Audit::create(['number' => 'ACTION/A', 'title' => 'Audyt akcji', 'company_id' => $this->company->id, 'manager_id' => $this->author->id, 'status' => 'draft']);
    foreach ([$this->project, $this->audit] as $owner) {
        $owner->members()->attach([$this->recipient->id, $this->participant->id, $this->other->id]);
    }
});

test('task details return to the originating filtered list without browser history', function () {
    $task = Task::create(['title' => 'Nawigacja zadania', 'assigned_to' => $this->recipient->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    $this->actingAs($this->recipient);
    foreach (['/my-board?q=test&status=todo', '/crm?tab=tasks&q=test#tasks', '/calendar?month=2026-12', '/projects/'.$this->project->id.'?tab=tasks', '/audits/'.$this->audit->id.'?tab=tasks'] as $origin) {
        $url = route('board.open', ['kind' => 'task', 'id' => $task->id, 'return_to' => $origin]);
        $this->get($url)->assertOk()->assertViewHas('returnUrl', $origin)->assertSee('data-task-back', false)->assertSee('Wróć');
        // A reload after changing status must keep the same destination.
        $this->withHeader('referer', $url)->get($url)->assertOk()->assertViewHas('returnUrl', $origin);
    }
});

test('task back navigation rejects external destinations and falls back on direct entry', function () {
    $task = Task::create(['title' => 'Bezpieczny powrót', 'assigned_to' => $this->recipient->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    $this->actingAs($this->recipient);
    foreach ([null, 'https://other.example/crm', '//other.example/crm', '/logout', '/my-board/open/task/'.$task->id, '/\\other.example/crm'] as $origin) {
        $this->get(route('board.open', ['kind' => 'task', 'id' => $task->id, 'return_to' => $origin]))->assertOk()->assertViewHas('returnUrl', route('board.mine'));
    }
    $this->withHeader('referer', url('/crm').'?tab=tasks')->get(route('board.open', ['kind' => 'task', 'id' => $task->id]))->assertOk()->assertViewHas('returnUrl', '/crm?tab=tasks');
});

test('only the author can permanently delete a CRM task regardless of recipient or administrator role', function () {
    $task = Task::create(['title' => 'Do usunięcia przez autora', 'assigned_to' => $this->recipient->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    $url = route('board.permanent-delete', ['crm', $task->id]);
    foreach ([$this->recipient, $this->other, $this->admin] as $user) {
        $this->actingAs($user)->deleteJson($url, ['revision' => 1])->assertForbidden();
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }
    $this->actingAs($this->author)->deleteJson($url, ['revision' => 99])->assertStatus(409);
    $this->deleteJson($url, ['revision' => 1])->assertOk();
    $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
});

test('project audit and schedule tasks cannot be permanently deleted from the board even by their author', function (string $kind) {
    $owner = $this->$kind;
    $stage = $owner->tasks()->create(['title' => 'Chroniony etap', 'assigned_to' => $this->author->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    $card = $stage->fresh()->scheduleCard;
    $manual = BoardTask::create([$kind.'_id' => $owner->id, 'title' => 'Chronione zadanie projektu', 'assigned_to' => $this->author->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    foreach ([$card, $manual] as $task) {
        $this->actingAs($this->author)->deleteJson(route('board.permanent-delete', ['board', $task->id]), ['revision' => $task->fresh()->revision])->assertForbidden();
        expect($task->fresh()->trashed())->toBeFalse();
    }
    expect($stage->fresh()->trashed())->toBeFalse();
    $this->get(route('board.mine'))->assertOk()->assertDontSee('data-board-delete', false);
})->with(['project', 'audit']);

test('recipient archives a task for its author participants and administrators but not other team viewers', function (string $kind) {
    $values = ['title' => 'Prywatne archiwum '.$kind, 'assigned_to' => $this->recipient->id, 'created_by' => $this->author->id, 'status' => 'in_progress'];
    $task = $kind === 'crm' ? Task::create($values + ['company_id' => $this->company->id]) : BoardTask::create($values + [$kind.'_id' => $this->$kind->id]);
    $task->participants()->attach($this->participant);
    $archiveKind = $kind === 'crm' ? 'crm' : 'board';
    $this->actingAs($this->recipient)->patchJson(route('board.archive', [$archiveKind, $task->id]), ['revision' => 1, 'restore' => false])->assertOk();
    expect($task->fresh()->status)->toBe('in_progress');
    foreach ([$this->author, $this->recipient, $this->participant, $this->admin] as $person) {
        $this->actingAs($person)->get(route('board.mine', ['archive' => 1]))->assertOk()->assertSee($task->title);
        $this->get(route('board.mine'))->assertOk()->assertDontSee($task->title);
    }
    $this->actingAs($this->other)->get(route('board.mine', ['archive' => 1]))->assertOk()->assertDontSee($task->title);
    expect(app(InternalChatAccess::class)->task($this->other, $archiveKind, $task->id))->toBeNull();
    expect(app(InternalChatAccess::class)->task($this->author, $archiveKind, $task->id))->not->toBeNull();
    $this->get(route('crm.index', ['tab' => 'trash']))->assertOk()->assertDontSee($task->title);
    $this->patchJson(route('board.archive', [$archiveKind, $task->id]), ['revision' => $kind === 'crm' ? $task->fresh()->board_revision : $task->fresh()->revision, 'restore' => true])->assertNotFound();
    if ($kind !== 'crm') {
        $this->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$this->$kind, 'tab' => 'tasks', 'board_archive' => 1]))->assertOk()->assertDontSee($task->title);
    }
    $this->actingAs($this->recipient)->patchJson(route('board.archive', [$archiveKind, $task->id]), ['revision' => $kind === 'crm' ? $task->fresh()->board_revision : $task->fresh()->revision, 'restore' => true])->assertOk();
})->with(['crm', 'project', 'audit']);

test('CRM lead and company views do not disclose archived tasks to unrelated people', function () {
    $lead = CrmOpportunity::create(['title' => 'Szansa publiczna w zespole', 'company_id' => $this->company->id, 'created_by' => $this->author->id, 'stage' => 'new_lead']);
    $task = Task::create(['title' => 'Ukryte archiwalne zadanie', 'company_id' => $this->company->id, 'crm_opportunity_id' => $lead->id, 'created_by' => $this->author->id, 'assigned_to' => $this->recipient->id, 'status' => 'todo']);
    $task->delete();
    $this->actingAs($this->other)->get(route('crm.index', ['tab' => 'pipeline']))->assertOk()->assertSee($lead->title)->assertDontSee($task->title);
    $this->get(route('companies.show', $this->company))->assertOk()->assertDontSee($task->title);
    $this->actingAs($this->author)->get(route('crm.index', ['tab' => 'trash']))->assertOk()->assertSee($task->title);
});

test('bulk deletion requires ownership of every selected task and works for an ordinary author', function () {
    $own = Task::create(['title' => 'Moje', 'assigned_to' => $this->author->id, 'created_by' => $this->author->id, 'status' => 'todo']);
    $foreign = Task::create(['title' => 'Zlecone przez inną osobę', 'assigned_to' => $this->author->id, 'created_by' => $this->recipient->id, 'status' => 'todo']);
    $payload = ['action' => 'delete', 'confirm' => 1, 'task_ids' => [$own->id, $foreign->id], 'revisions' => [$own->id => 1, $foreign->id => 1]];
    $this->actingAs($this->author)->post(route('crm.tasks.bulk-actions'), $payload)->assertForbidden();
    expect(Task::count())->toBe(2);
    $this->post(route('crm.tasks.bulk-actions'), array_replace($payload, ['task_ids' => [$own->id]]))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('tasks', ['id' => $own->id]);
    $this->assertDatabaseHas('tasks', ['id' => $foreign->id]);
});

test('task cards use compact ordered icon actions and protect received tasks', function () {
    Task::create(['title' => 'Własne zadanie z opisem', 'description' => 'Pełny opis zadania dla użytkownika.', 'created_by' => $this->author->id, 'assigned_to' => $this->author->id, 'status' => 'todo', 'due_date' => today()->subDays(2)]);
    Task::create(['title' => 'Otrzymane zadanie', 'created_by' => $this->recipient->id, 'assigned_to' => $this->author->id, 'status' => 'in_progress', 'due_date' => today()->subDay()]);
    $response = $this->actingAs($this->author)->get(route('board.mine'))->assertOk()->assertSee('board-card-status', false)->assertSee('ti ti-eye')->assertSee('ti ti-messages')->assertDontSee('>Podgląd</a>', false)->assertDontSee('>Zapytaj o zadanie</button>', false)->assertDontSee('<label class="board-status-label">', false);
    if (getenv('TASK_ACTIONS_QA')) {
        File::ensureDirectoryExists(base_path('tmp'));
        file_put_contents(base_path('tmp/task-actions-render.html'), $response->getContent());
    }
});

test('read only authors cannot archive or delete tasks', function () {
    $task = Task::create(['title' => 'Tylko odczyt', 'created_by' => $this->author->id, 'assigned_to' => $this->author->id, 'status' => 'todo']);
    $this->author->givePermissionTo('system.full_read_only');
    $this->actingAs($this->author)->deleteJson(route('board.permanent-delete', ['crm', $task->id]), ['revision' => 1])->assertForbidden();
    $this->patchJson(route('board.archive', ['crm', $task->id]), ['revision' => 1, 'restore' => false])->assertForbidden();
    expect($task->fresh()->trashed())->toBeFalse();
});
