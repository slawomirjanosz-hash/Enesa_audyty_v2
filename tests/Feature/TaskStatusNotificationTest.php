<?php

use App\Mail\TaskStatusChanged;
use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskCompletionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

test('only opted in creators receive actual status changes', function (string $model) {
    Mail::fake();
    $creator = User::factory()->create();
    $assignee = User::factory()->create();
    $task = $model::create(['title' => 'Zadanie obserwowane', 'created_by' => $creator->id, 'assigned_to' => $assignee->id, 'status' => 'todo']);
    $task->update(['status' => 'in_progress']);
    Mail::assertNothingSent();
    $task->forceFill(['notify_creator_on_status_change' => true])->saveQuietly();
    $this->actingAs($assignee);
    $task->update(['status' => 'done']);
    $task->update(['status' => 'done', 'title' => 'Nowa nazwa']);
    Mail::assertSent(TaskStatusChanged::class, fn ($mail) => $mail->hasTo($creator->email)
        && ! $mail->hasTo($assignee->email) && $mail->previousStatus === 'in_progress' && $mail->currentStatus === 'done'
        && $mail->changedBy === $assignee->name);
    Mail::assertSentCount(1);
    try {
        DB::transaction(function () use ($task) {
            $task->update(['status' => 'todo']);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    Mail::assertSentCount(1);
})->with(['crm' => [Task::class], 'board' => [BoardTask::class]]);

test('creator opts in from crm calendar and my board task creation without receiving a creation status email', function (string $source, bool $subscribe) {
    Mail::fake();
    $creator = User::factory()->create();
    $creator->assignRole(Role::findOrCreate('admin'));
    $data = ['title' => 'Nowe zadanie', 'assigned_to' => $creator->id, 'status' => 'in_progress', 'priority' => 'medium', 'due_date' => today()->format('Y-m-d'), 'scheduled_time' => '12:00', 'calendar_kind' => 'task'];
    if ($subscribe) {
        $data['notify_creator_on_status_change'] = '1';
    }
    if ($source === 'board') {
        $data['return_to_board'] = '1';
    }
    $this->actingAs($creator)->post(route($source === 'calendar' ? 'calendar.store' : 'crm.tasks.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $task = Task::where('title', 'Nowe zadanie')->sole();
    expect($task->notify_creator_on_status_change)->toBe($subscribe);
    Mail::assertNothingSent();
    $task->update(['status' => 'done']);
    $subscribe ? Mail::assertSent(TaskStatusChanged::class, fn ($mail) => $mail->hasTo($creator->email)) : Mail::assertNothingSent();
})->with(['crm', 'calendar', 'board'])->with([true, false]);

test('shared confirmations send emails only when the overall status changes', function () {
    Mail::fake();
    $creator = User::factory()->create();
    $first = User::factory()->create();
    $second = User::factory()->create();
    $third = User::factory()->create();
    $task = Task::create(['title' => 'Wspólne', 'created_by' => $creator->id, 'assigned_to' => $first->id, 'status' => 'todo']);
    $task->participants()->sync([$second->id, $third->id]);
    $task->forceFill(['notify_creator_on_status_change' => true])->saveQuietly();
    foreach ([$first, $second, $third] as $i => $person) {
        app(TaskCompletionService::class)->confirmFor($task, $person->id, true, $person);
        $task->save();
        Mail::assertSentCount($i === 2 ? 2 : 1);
    }
    expect($task->status)->toBe('done');
    expect((new TaskStatusChanged('Test', 'todo', 'done', $first->name))->render())->toContain('To Do', 'Zrobione');
});

test('project and audit creation preserves creator subscription through later edits', function (string $kind) {
    Mail::fake();
    $creator = User::factory()->create();
    $creator->assignRole(Role::findOrCreate('admin'));
    $company = Company::create(['name' => 'Firma', 'company_type' => 'client', 'status' => 'active']);
    $owner = $kind === 'project'
        ? Project::create(['number' => 'MAIL/P', 'name' => 'Projekt', 'company_id' => $company->id, 'manager_id' => $creator->id, 'status' => 'active'])
        : Audit::create(['number' => 'MAIL/A', 'title' => 'Audyt', 'company_id' => $company->id, 'manager_id' => $creator->id, 'status' => 'draft']);
    $this->actingAs($creator)->postJson(route('board.store', [$kind, $owner->id]), ['title' => 'Obserwowane', 'status' => 'in_progress', 'assigned_to' => $creator->id, 'notify_creator_on_status_change' => '1'])->assertSuccessful();
    $task = BoardTask::where('title', 'Obserwowane')->sole();
    expect($task->notify_creator_on_status_change)->toBeTrue();
    Mail::assertNothingSent();
    $this->putJson(route('board.update', $task), ['title' => 'Zakończone', 'status' => 'done', 'assigned_to' => $creator->id, 'revision' => $task->revision, 'notify_creator_on_status_change' => false])->assertSuccessful();
    expect($task->fresh()->notify_creator_on_status_change)->toBeTrue();
    Mail::assertSent(TaskStatusChanged::class, fn ($mail) => $mail->hasTo($creator->email));
})->with(['project', 'audit']);
