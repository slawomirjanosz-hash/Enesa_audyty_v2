<?php

use App\Models\ActivityLog;
use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->actor->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Edycja uczestników', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['number' => 'PART/P', 'name' => 'Projekt uczestników', 'company_id' => $this->company->id, 'manager_id' => $this->actor->id, 'status' => 'active']);
    $this->audit = Audit::create(['number' => 'PART/A', 'title' => 'Audyt uczestników', 'company_id' => $this->company->id, 'manager_id' => $this->actor->id, 'status' => 'draft']);
    $this->first = User::factory()->create();
    $this->second = User::factory()->create();
    foreach ([$this->first, $this->second] as $user) {
        $user->assignRole(Role::findOrCreate('participant_editor'));
        foreach (['projects.view', 'projects.schedule.view', 'projects.schedule.manage', 'audits.view', 'audits.schedule.manage', 'crm.view', 'crm.tasks.own.manage'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name));
        }
        $this->project->members()->attach($user);
        $this->audit->members()->attach($user);
    }
    $this->actingAs($this->actor);
});

test('project and audit card editors add replace and clear participants with optimistic locking', function (string $kind) {
    $owner = $this->$kind;
    $card = BoardTask::create([$kind.'_id' => $owner->id, 'title' => 'Edytowane zadanie', 'status' => 'todo', 'created_by' => $this->actor->id, 'assigned_to' => $this->first->id]);
    $card->participants()->attach($this->second);
    $this->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$owner, 'tab' => 'tasks']))->assertOk()->assertSee('can_manage_participants', false)->assertSee('data-task-participant-picker', false);
    $data = ['title' => 'Po zmianie', 'status' => 'todo', 'assigned_to' => $this->first->id, 'revision' => 1, 'participants' => [$this->first->id, $this->second->id]];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect($card->fresh()->participants->pluck('id')->all())->toBe([$this->second->id]);
    $this->putJson(route('board.update', $card), $data)->assertStatus(409);
    $data['revision'] = 2;
    $data['participants'] = [];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect($card->fresh()->participants)->toBeEmpty();
    unset($data['participants']);
    $data['revision'] = 3;
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect($card->fresh()->revision)->toBe(4);
    expect(ActivityLog::where('auditable_type', BoardTask::class)->where('auditable_id', $card->id)->where('subject_label', 'Uczestnicy zadania: Po zmianie')->exists())->toBeTrue();
})->with(['project', 'audit']);

test('forged participant changes roll back other edits and never add outsiders or clients', function () {
    $card = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Oryginał', 'status' => 'todo', 'created_by' => $this->actor->id, 'assigned_to' => $this->first->id]);
    $data = ['title' => 'Nie zapisz', 'status' => 'todo', 'assigned_to' => $this->first->id, 'revision' => 1, 'participants' => [$this->second->id]];
    $this->actingAs($this->first)->putJson(route('board.update', $card), $data)->assertForbidden();
    expect($card->fresh()->title)->toBe('Oryginał');
    $outsider = User::factory()->create();
    $outsider->assignRole(Role::findOrCreate('client_user'));
    $this->project->members()->attach($outsider);
    $data['participants'] = [$outsider->id];
    $this->actingAs($this->actor)->putJson(route('board.update', $card), $data)->assertUnprocessable()->assertJsonValidationErrors('participants');
    expect($card->fresh()->title)->toBe('Oryginał')->and($card->fresh()->revision)->toBe(1);
    $this->actingAs($outsider)->putJson(route('board.update', $card), $data)->assertForbidden();
});

test('adding a participant reopens completion and removing them cleans their confirmations', function () {
    $card = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Zakończone', 'status' => 'done', 'created_by' => $this->actor->id, 'assigned_to' => $this->first->id]);
    $data = ['title' => 'Zakończone', 'status' => 'done', 'assigned_to' => $this->first->id, 'revision' => 1, 'participants' => [$this->second->id]];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect($card->fresh()->status)->toBe('in_progress');
    $card->fresh()->forceFill(['completion_confirmations' => [$this->first->id => now()->toIso8601String(), $this->second->id => now()->toIso8601String()]])->save();
    $data['revision'] = 2;
    $data['status'] = 'in_progress';
    $data['participants'] = [];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect(array_keys($card->fresh()->completion_confirmations ?? []))->not->toContain($this->second->id);
});

test('ordinary edits retain an existing inactive participant but cannot newly assign them after removal', function () {
    $card = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Zachowaj osoby', 'status' => 'todo', 'created_by' => $this->actor->id, 'assigned_to' => $this->first->id]);
    $card->participants()->attach($this->second);
    $this->second->update(['is_active' => false]);
    $data = ['title' => 'Zmieniona nazwa', 'status' => 'todo', 'assigned_to' => $this->first->id, 'revision' => 1, 'participants' => [$this->second->id]];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    expect($card->fresh()->participants->pluck('id')->all())->toBe([$this->second->id]);
    $data['revision'] = 2;
    $data['participants'] = [];
    $this->putJson(route('board.update', $card), $data)->assertOk();
    $data['revision'] = 3;
    $data['participants'] = [$this->second->id];
    $this->putJson(route('board.update', $card), $data)->assertUnprocessable();
    expect($card->fresh()->participants)->toBeEmpty();
});

test('CRM edit form saves and clears participants without altering them on legacy partial requests', function () {
    $task = Task::create(['title' => 'Zadanie CRM', 'company_id' => $this->company->id, 'assigned_to' => $this->first->id, 'created_by' => $this->actor->id, 'status' => 'todo', 'priority' => 'medium']);
    $this->get(route('crm.index', ['tab' => 'tasks']))->assertOk()->assertSee('id="edit-task-revision"', false);
    $data = ['title' => 'Zadanie CRM', 'status' => 'todo', 'priority' => 'medium', 'participants_present' => 1, 'revision' => $task->fresh()->board_revision, 'participants' => [$this->second->id]];
    $this->put(route('crm.tasks.update', $task), $data)->assertSessionHasNoErrors();
    expect($task->fresh()->participants->pluck('id')->all())->toBe([$this->second->id]);
    $this->put(route('crm.tasks.update', $task), $data)->assertStatus(409);
    $legacy = ['title' => 'Nowa nazwa', 'status' => 'todo', 'priority' => 'medium'];
    $this->put(route('crm.tasks.update', $task), $legacy)->assertSessionHasNoErrors();
    expect($task->fresh()->participants->pluck('id')->all())->toBe([$this->second->id]);
    $this->put(route('crm.tasks.update', $task), $legacy + ['participants_present' => 1, 'revision' => $task->fresh()->board_revision])->assertSessionHasNoErrors();
    expect($task->fresh()->participants)->toBeEmpty();
});

test('unauthorised CRM people edits are rejected atomically while ordinary edits remain allowed', function () {
    $task = Task::create(['title' => 'Bez zmiany osób', 'company_id' => $this->company->id, 'assigned_to' => $this->first->id, 'created_by' => $this->actor->id, 'status' => 'todo', 'priority' => 'medium']);
    $data = ['title' => 'Nie zapisz', 'status' => 'todo', 'priority' => 'medium', 'participants_present' => 1, 'revision' => $task->fresh()->board_revision, 'participants' => [$this->second->id]];
    $this->actingAs($this->first)->put(route('crm.tasks.update', $task), $data)->assertForbidden();
    expect($task->fresh()->title)->toBe('Bez zmiany osób');
    $this->put(route('crm.tasks.update', $task), ['title' => 'Zmieniony opis', 'status' => 'todo', 'priority' => 'medium'])->assertSessionHasNoErrors();
});
