<?php

use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\Project;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 5, 1)->startOfDay());
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($this->admin);
});

afterEach(fn () => $this->travelBack());

function undoOwner(string $module, User $admin): Project|Audit
{
    return $module === 'projects'
        ? Project::create(['number' => 'UNDO/P/'.Project::count(), 'name' => 'Cofanie projektu', 'status' => 'active', 'manager_id' => $admin->id])
        : Audit::create(['number' => 'UNDO/A', 'title' => 'Cofanie audytu', 'status' => 'draft', 'manager_id' => $admin->id, 'company_id' => Company::create(['name' => 'Firma cofania', 'status' => 'active'])->id]);
}

test('undo restores the dragged stage dependent dates and linked task dates in both modules', function (string $module) {
    $owner = undoOwner($module, $this->admin);
    $source = $owner->tasks()->create(['title' => 'Technologia', 'start_date' => '2026-05-01', 'due_date' => '2026-05-10', 'progress' => 0, 'status' => 'todo']);
    $next = $owner->tasks()->create(['title' => 'Elektryka', 'start_date' => '2026-05-15', 'due_date' => '2026-05-20', 'depends_on_task_id' => $source->id]);
    $card = BoardTask::create(['title' => 'Powiązane zadanie', 'stage_task_id' => $next->id, 'stage_offset_days' => 1, 'due_date' => '2026-05-21']);
    $response = $this->patchJson(route($module.'.tasks.update', [$owner, $source]), ['progress' => 0, 'start_date' => '2026-05-03', 'due_date' => '2026-05-12', 'gantt_undo' => true])->assertOk();
    $token = $response->json('gantt_undo_token');
    expect($token)->toBeString()->and($next->fresh()->due_date->toDateString())->toBe('2026-05-22')->and($card->fresh()->due_date->toDateString())->toBe('2026-05-23');
    $this->postJson(route($module.'.gantt.undo', $owner), ['token' => $token])->assertOk()->assertJsonCount(2, 'project_tasks');
    expect($source->fresh()->start_date->toDateString())->toBe('2026-05-01')->and($next->fresh()->due_date->toDateString())->toBe('2026-05-20')->and($card->fresh()->due_date->toDateString())->toBe('2026-05-21');
    $this->postJson(route($module.'.gantt.undo', $owner), ['token' => $token])->assertConflict();
    if ($dir = getenv('GANTT_UNDO_QA')) {
        file_put_contents($dir.'/'.$module.'-undo.html', $this->get(route($module.'.show', [$owner, 'tab' => $module === 'projects' ? 'gantt' : 'schedule']))->getContent());
    }
})->with(['projects', 'audits']);

test('progress and reordering can be undone sequentially without losing original completion time', function (string $module) {
    $owner = undoOwner($module, $this->admin);
    $one = $owner->tasks()->create(['title' => 'Jeden', 'start_date' => '2026-05-01', 'due_date' => '2026-05-10', 'progress' => 100, 'status' => 'done', 'project_position' => 0]);
    $two = $owner->tasks()->create(['title' => 'Dwa', 'project_position' => 1]);
    $completed = $one->fresh()->completed_at->toDateTimeString();
    $this->travelTo(now()->addDay());
    $progressToken = $this->patchJson(route($module.'.tasks.update', [$owner, $one]), ['progress' => 40, 'gantt_undo' => true])->assertOk()->json('gantt_undo_token');
    $orderToken = $this->postJson(route($module.'.tasks.reorder', $owner), ['order' => [$two->id, $one->id]])->assertOk()->json('gantt_undo_token');
    $this->postJson(route($module.'.gantt.undo', $owner), ['token' => $orderToken])->assertOk();
    expect($one->fresh()->project_position)->toBe(0)->and($two->fresh()->project_position)->toBe(1);
    $this->postJson(route($module.'.gantt.undo', $owner), ['token' => $progressToken])->assertOk();
    expect($one->fresh()->progress)->toBe(100)->and($one->fresh()->completed_at->toDateTimeString())->toBe($completed);
})->with(['projects', 'audits']);

test('undo rejects changed stages wrong users foreign owners expired and modified tokens', function () {
    $owner = undoOwner('projects', $this->admin);
    $task = $owner->tasks()->create(['title' => 'Etap', 'start_date' => '2026-05-01', 'due_date' => '2026-05-10', 'progress' => 0]);
    $token = $this->patchJson(route('projects.tasks.update', [$owner, $task]), ['progress' => 30, 'gantt_undo' => true])->assertOk()->json('gantt_undo_token');
    $other = undoOwner('projects', $this->admin);
    $this->postJson(route('projects.gantt.undo', $other), ['token' => $token])->assertForbidden();
    $secondAdmin = User::factory()->create();
    $secondAdmin->assignRole('superadmin');
    $this->actingAs($secondAdmin)->postJson(route('projects.gantt.undo', $owner), ['token' => $token])->assertForbidden();
    $reader = User::factory()->create();
    $this->actingAs($reader)->postJson(route('projects.gantt.undo', $owner), ['token' => $token])->assertForbidden();
    $this->actingAs($this->admin)->postJson(route('projects.gantt.undo', $owner), ['token' => $token.'broken'])->assertUnprocessable();
    $task->update(['progress' => 60]);
    $this->postJson(route('projects.gantt.undo', $owner), ['token' => $token])->assertConflict();
    expect($task->fresh()->progress)->toBe(60);
    $this->travelTo(now()->addDays(2));
    $this->postJson(route('projects.gantt.undo', $owner), ['token' => $token])->assertConflict();
});

test('one gesture restores every save atomically and rolls back a partially invalid undo', function () {
    $owner = undoOwner('projects', $this->admin);
    $one = $owner->tasks()->create(['title' => 'Jeden', 'progress' => 0]);
    $two = $owner->tasks()->create(['title' => 'Dwa', 'progress' => 0]);
    $first = $this->patchJson(route('projects.tasks.update', [$owner, $one]), ['progress' => 30, 'gantt_undo' => true])->assertOk()->json('gantt_undo_token');
    $second = $this->patchJson(route('projects.tasks.update', [$owner, $two]), ['progress' => 40, 'gantt_undo' => true])->assertOk()->json('gantt_undo_token');
    $this->postJson(route('projects.gantt.undo', $owner), ['tokens' => ['invalid', $second]])->assertUnprocessable();
    expect($two->fresh()->progress)->toBe(40);
    $this->postJson(route('projects.gantt.undo', $owner), ['tokens' => [$first, $second]])->assertOk();
    expect($one->fresh()->progress)->toBe(0)->and($two->fresh()->progress)->toBe(0);
});
