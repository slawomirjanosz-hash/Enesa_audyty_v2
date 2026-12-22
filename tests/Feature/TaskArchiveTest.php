<?php

use App\Models\BoardTask;
use App\Models\CrmOpportunity;
use App\Models\Task;
use App\Services\TaskReminderSelection;

test('tasks archive and restore without losing owner lead or participants', function () {
    [$admin, $project, $audit] = boardFixture();
    $lead = CrmOpportunity::create(['company_id' => $project->company_id, 'title' => 'Szansa archiwalna', 'stage' => 'new_lead', 'created_by' => $admin->id]);
    $tasks = [
        ['board', BoardTask::create(['project_id' => $project->id, 'title' => 'Archiwalne projektowe', 'assigned_to' => $admin->id, 'status' => 'done'])],
        ['board', BoardTask::create(['audit_id' => $audit->id, 'title' => 'Archiwalne audytowe', 'assigned_to' => $admin->id, 'status' => 'done'])],
        ['crm', Task::create(['crm_opportunity_id' => $lead->id, 'company_id' => $project->company_id, 'title' => 'Archiwalne CRM', 'assigned_to' => $admin->id, 'status' => 'done'])],
    ];
    $this->actingAs($admin);
    foreach ($tasks as [$kind, $task]) {
        $this->patchJson(route('board.archive', [$kind, $task->id]), ['revision' => 1, 'restore' => false])->assertOk();
        $this->assertSoftDeleted($task->getTable(), ['id' => $task->id]);
        $this->get(route('board.mine'))->assertDontSee($task->title);
        $this->get(route('board.mine', ['archive' => 1]))->assertOk()->assertSee($task->title)->assertSee('Przywróć');
        $this->get(route('crm.index', ['tab' => 'trash']))->assertOk()->assertSee($task->title);
    }
    $this->get(route('projects.show', [$project, 'tab' => 'tasks', 'board_archive' => 1]))->assertOk()->assertSee('Archiwalne projektowe')->assertDontSee('Archiwalne audytowe');
    $this->get(route('audits.show', [$audit, 'tab' => 'tasks', 'board_archive' => 1]))->assertOk()->assertSee('Archiwalne audytowe');
    $this->get(route('crm.index', ['tab' => 'pipeline']))->assertOk()->assertSee('Archiwalne CRM');
    if (getenv('ARCHIVE_BOARD_QA')) {
        file_put_contents(base_path('tmp/archive-board.html'), $this->get(route('board.mine', ['archive' => 1]))->getContent());
        file_put_contents(base_path('tmp/archive-crm.html'), $this->get(route('crm.index', ['tab' => 'trash']))->getContent());
    }
    foreach ($tasks as [$kind, $task]) {
        $this->patchJson(route('board.archive', [$kind, $task->id]), ['revision' => 1, 'restore' => true])->assertStatus(409);
        $fresh = $task->fresh();
        $revision = $kind === 'board' ? $fresh->revision : $fresh->board_revision;
        $this->patchJson(route('board.archive', [$kind, $task->id]), ['revision' => $revision, 'restore' => true])->assertOk();
        expect($task->fresh()->trashed())->toBeFalse();
        $this->get(route('board.mine'))->assertSee($task->title);
    }
    expect($tasks[2][1]->fresh()->crm_opportunity_id)->toBe($lead->id);
});

test('archive permission follows task write permission not team visibility', function () {
    [$admin, $project] = boardFixture();
    $worker = boardWorker($project);
    $worker->givePermissionTo('board.team.view');
    $own = BoardTask::create(['project_id' => $project->id, 'title' => 'Własne', 'created_by' => $worker->id, 'assigned_to' => $worker->id, 'status' => 'done']);
    $foreign = BoardTask::create(['project_id' => $project->id, 'title' => 'Cudze', 'assigned_to' => $admin->id]);
    $crm = Task::create(['company_id' => $project->company_id, 'title' => 'Cudze CRM', 'assigned_to' => $admin->id, 'status' => 'todo']);
    $this->actingAs($worker)->patchJson(route('board.archive', ['board', $own->id]), ['revision' => 1, 'restore' => false])->assertOk();
    foreach (['board' => $foreign, 'crm' => $crm] as $kind => $task) {
        $this->patchJson(route('board.archive', [$kind, $task->id]), ['revision' => 1, 'restore' => false])->assertForbidden();
    }
    $project->members()->detach($worker);
    $this->patchJson(route('board.archive', ['board', $own->id]), ['revision' => 2, 'restore' => true])->assertForbidden();
    $this->get(route('board.mine', ['archive' => 1]))->assertOk()
        ->assertViewHas('cards', fn ($cards) => ! $cards->contains(fn ($card) => ! $card->relationLoaded('crmTask') && $card->id === $own->id));
    $schedule = Task::create(['project_id' => $project->id, 'title' => 'Etap', 'status' => 'todo']);
    $this->actingAs($admin)->patchJson(route('board.archive', ['crm', $schedule->id]), ['revision' => 1, 'restore' => false])->assertNotFound();
});

test('archiving any status preserves its value and confirmations across modules and hides active tasks', function (string $kind, string $status) {
    [$admin, $project, $audit] = boardFixture();
    $values = ['title' => 'Zachowany status '.$kind.' '.$status, 'assigned_to' => $admin->id, 'created_by' => $admin->id, 'status' => $status, 'due_date' => today()->subDays(3)];
    $task = $kind === 'crm' ? Task::create($values + ['company_id' => $project->company_id]) : BoardTask::create($values + [$kind.'_id' => ($kind === 'project' ? $project : $audit)->id]);
    $before = $task->fresh()->completion_confirmations;
    $this->actingAs($admin)->patchJson(route('board.archive', [$kind === 'crm' ? 'crm' : 'board', $task->id]), ['revision' => 1, 'restore' => false])->assertOk();
    expect($task->fresh()->status)->toBe($status)->and($task->fresh()->completion_confirmations)->toBe($before);
    $this->get(route('board.mine'))->assertOk()->assertDontSee($task->title);
    $this->get(route('board.mine', ['archive' => 1]))->assertOk()->assertSee($task->title)->assertSee('aria-label="Archiwum zadań"', false)->assertDontSee('class="board-columns"', false)->assertDontSee('data-card-status', false);
    expect(app(TaskReminderSelection::class)->groups()->flatten(1)->contains(fn ($item) => $item::class === $task::class && $item->id === $task->id))->toBeFalse();
    $this->patchJson(route('board.archive', [$kind === 'crm' ? 'crm' : 'board', $task->id]), ['revision' => $kind === 'crm' ? $task->fresh()->board_revision : $task->fresh()->revision, 'restore' => true])->assertOk();
    expect($task->fresh()->status)->toBe($status);
})->with(['crm', 'project', 'audit'])->with(['todo', 'in_progress', 'done']);

test('archive sorting runs before pagination without exposing another users tasks', function () {
    [$admin,$project] = boardFixture();
    $worker = boardWorker($project);
    foreach (range(1, 95) as $i) {
        $card = BoardTask::create(['project_id' => $project->id, 'title' => sprintf('Sort %03d', $i), 'assigned_to' => $worker->id, 'created_by' => $admin->id, 'status' => 'todo']);
        $card->delete();
    }
    $hidden = BoardTask::create(['project_id' => $project->id, 'title' => 'ZZZ hidden', 'assigned_to' => $admin->id, 'status' => 'todo']);
    $hidden->delete();
    $this->actingAs($worker)->get(route('board.mine', ['archive' => 1, 'archive_sort' => 'title', 'archive_direction' => 'desc']))->assertOk()->assertViewHas('cards', fn ($cards) => $cards->first()->title === 'Sort 095' && $cards->total() === 95)->assertDontSee('ZZZ hidden');
    $this->get(route('board.mine', ['archive' => 1, 'archive_sort' => 'title', 'archive_direction' => 'asc']))->assertOk()->assertViewHas('cards', fn ($cards) => $cards->first()->title === 'Sort 001');
    $this->get(route('board.mine', ['archive' => 1, 'archive_sort' => 'not_a_column']))->assertOk();
});

test('archived unfinished schedule tasks stay archived after schedule changes in projects and audits', function (string $kind) {
    [$admin,$project,$audit] = boardFixture();
    $owner = $kind === 'project' ? $project : $audit;
    $worker = boardWorker($project);
    $audit->members()->attach($worker);
    $stage = $owner->tasks()->create(['title' => 'Etap do archiwum', 'assigned_to' => $worker->id, 'created_by' => $admin->id, 'status' => 'in_progress', 'due_date' => today()->subDays(2)]);
    $card = $stage->fresh()->scheduleCard;
    $this->actingAs($admin)->patchJson(route('board.archive', ['board', $card->id]), ['revision' => $card->revision, 'restore' => false])->assertOk();
    $stage->update(['title' => 'Etap po zmianie', 'due_date' => today()->addDays(3)]);
    expect(BoardTask::where('source_stage_id', $stage->id)->exists())->toBeFalse();
    expect(BoardTask::withTrashed()->where('source_stage_id', $stage->id)->count())->toBe(1);
    expect($card->fresh()->status)->toBe('in_progress')->and($card->fresh()->trashed())->toBeTrue();
    expect(app(TaskReminderSelection::class)->groups()->flatten(1)->contains(fn ($item) => ($item instanceof BoardTask && $item->id === $card->id) || ($item instanceof Task && $item->id === $stage->id)))->toBeFalse();
})->with(['project', 'audit']);
