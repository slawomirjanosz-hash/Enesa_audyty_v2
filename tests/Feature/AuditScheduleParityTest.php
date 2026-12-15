<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectScheduleDelayService;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 5, 1)->startOfDay());
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Gantt QA', 'status' => 'active']);
    $this->audit = Audit::create(['company_id' => $this->company->id, 'number' => 'AUD/GANTT', 'title' => 'Audyt Gantt', 'manager_id' => $this->admin->id, 'status' => 'in_progress', 'public_gantt_token' => str_repeat('A', 48)]);
    $this->audit->members()->attach($this->admin);
    $this->actingAs($this->admin);
});

afterEach(fn () => $this->travelBack());

test('audit stages store costs and participants and reject foreign people dependencies and cycles', function () {
    $data = ['title' => 'Etap pomiarów', 'start_date' => '2026-05-01', 'due_date' => '2026-05-10', 'progress' => 0, 'status' => 'todo', 'priority' => 'medium', 'schedule_cost' => '123.45', 'participant_ids' => [$this->admin->id]];
    $this->postJson(route('audits.tasks.store', $this->audit), $data)->assertSuccessful();
    $task = $this->audit->tasks()->firstOrFail();
    expect($task->schedule_cost)->toBe('123.45')->and($task->participants->modelKeys())->toBe([$this->admin->id]);
    $outsider = User::factory()->create();
    $this->patchJson(route('audits.tasks.update', [$this->audit, $task]), ['progress' => 10, 'participant_ids' => [$outsider->id]])->assertUnprocessable();
    $project = Project::create(['number' => 'FOREIGN', 'name' => 'Obcy projekt', 'status' => 'active']);
    $foreign = $project->tasks()->create(['title' => 'Obcy etap']);
    $this->patchJson(route('audits.tasks.update', [$this->audit, $task]), ['progress' => 10, 'depends_on_task_id' => $foreign->id])->assertUnprocessable();
    $next = $this->audit->tasks()->create(['title' => 'Następny', 'depends_on_task_id' => $task->id]);
    $this->patchJson(route('audits.tasks.update', [$this->audit, $task]), ['progress' => 10, 'depends_on_task_id' => $next->id])->assertUnprocessable();
    $this->patchJson(route('audits.tasks.update', [$this->audit, $task]), ['progress' => 20, 'schedule_cost' => null, 'participant_ids' => []])->assertOk()->assertJsonPath('participant_ids', []);
    expect($task->fresh()->schedule_cost)->toBeNull()->and($task->fresh()->participants)->toHaveCount(0);
    $this->actingAs($outsider)->patchJson(route('audits.tasks.update', [$this->audit, $task]), ['progress' => 100])->assertForbidden();
});

test('audit delay propagation freezes completion preserves source dates and public token', function () {
    $source = $this->audit->tasks()->create(['title' => 'Technologia', 'start_date' => '2026-05-01', 'due_date' => '2026-05-10', 'progress' => 0, 'status' => 'todo']);
    $next = $this->audit->tasks()->create(['title' => 'Elektryka', 'start_date' => '2026-05-15', 'due_date' => '2026-05-20', 'depends_on_task_id' => $source->id]);
    $this->travelTo(now()->setDate(2026, 5, 12));
    $this->artisan('projects:sync-schedule-delays')->assertSuccessful();
    expect($source->fresh()->due_date->toDateString())->toBe('2026-05-10')->and($next->fresh()->start_date->toDateString())->toBe('2026-05-17');
    $this->patchJson(route('audits.tasks.update', [$this->audit, $source]), ['progress' => 100])->assertOk()->assertJsonPath('overdue_days', 2)->assertJsonCount(2, 'project_tasks');
    $this->travelTo(now()->addDays(5));
    app(ProjectScheduleDelayService::class)->syncAudit($this->audit->id);
    expect($next->fresh()->due_date->toDateString())->toBe('2026-05-22');
    $this->get(route('audits.public-gantt', str_repeat('A', 48)))->assertOk()->assertSee('/js/gantt-pan.js')->assertSee('/js/project-gantt-delays.js')->assertDontSee('schedule_cost');
    expect($this->audit->fresh()->public_gantt_token)->toBe(str_repeat('A', 48));
});

test('project audit and client render shared panning while clients receive no stage prices', function () {
    for ($i = 0; $i < 25; $i++) {
        $this->audit->tasks()->create(['title' => 'Etap '.$i, 'start_date' => '2026-05-01', 'due_date' => '2026-12-01', 'schedule_cost' => '9182.37', 'project_position' => $i]);
    }
    $response = $this->get(route('audits.show', [$this->audit, 'tab' => 'schedule']))->assertOk()->assertSee('/js/gantt-pan.js')->assertSee('gantt-task-cost')->assertSee('gantt-participants');
    if ($dir = getenv('GANTT_PAN_QA')) {
        file_put_contents($dir.'/audit.html', $response->getContent());
    }
    $project = Project::create(['number' => 'PAN/1', 'name' => 'Projekt Gantt', 'status' => 'active', 'manager_id' => $this->admin->id]);
    foreach ($this->audit->tasks as $task) {
        $project->tasks()->create($task->only(['title', 'start_date', 'due_date', 'project_position']));
    }
    $response = $this->get(route('projects.show', [$project, 'tab' => 'gantt']))->assertOk()->assertSee('/js/gantt-pan.js');
    if ($dir = getenv('GANTT_PAN_QA')) {
        file_put_contents($dir.'/project.html', $response->getContent());
    }
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($this->company);
    $response = $this->actingAs($client)->get(route('client.audits.show', [$this->audit, 'tab' => 'schedule']))->assertOk()->assertDontSee('9182.37')->assertDontSee('id="gantt-task-cost"', false);
    expect($response->viewData('timelineItems')->first())->not->toHaveKey('schedule_cost');
    if ($dir = getenv('GANTT_PAN_QA')) {
        file_put_contents($dir.'/client.html', $response->getContent());
    }
});
