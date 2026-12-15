<?php

namespace App\Services;

use App\Models\Audit;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ScheduleUndoService
{
    public function undoGesture(Project|Audit $owner, int $userId, array $tokens): void
    {
        // One library gesture may save several bars. Restore all of them or none of them.
        DB::transaction(function () use ($owner, $userId, $tokens) {
            foreach (array_reverse($tokens) as $token) {
                $this->undo($owner, $userId, $token);
            }
        }, 3);
    }

    public function record(Project|Audit $owner, int $userId, callable $change): ?string
    {
        return DB::transaction(function () use ($owner, $userId, $change) {
            $owner->newQuery()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $before = $this->states($owner);
            $change();
            $after = $this->states($owner);
            $changed = array_filter($after, fn ($state, $id) => isset($before[$id]) && $before[$id] !== $state, ARRAY_FILTER_USE_BOTH);
            if (! $changed) {
                return null;
            }

            // Authenticated encryption keeps the restore values private and impossible to edit in the browser.
            return Crypt::encryptString(json_encode([
                'owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->id, 'user_id' => $userId,
                'expires' => now()->addDay()->timestamp,
                'before' => array_intersect_key($before, $changed), 'after' => $changed,
            ], JSON_THROW_ON_ERROR));
        }, 3);
    }

    public function undo(Project|Audit $owner, int $userId, string $token): void
    {
        try {
            $entry = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            abort(422, 'Nieprawidłowa historia zmian harmonogramu.');
        }
        abort_unless(($entry['owner_type'] ?? null) === $owner->getMorphClass() && ($entry['owner_id'] ?? null) === $owner->id && ($entry['user_id'] ?? null) === $userId, 403);
        abort_if(($entry['expires'] ?? 0) < now()->timestamp, 409, 'Historia cofania wygasła. Odśwież harmonogram.');
        DB::transaction(function () use ($owner, $entry) {
            $owner->newQuery()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $current = $this->states($owner);
            foreach ($entry['after'] as $id => $state) {
                abort_unless(isset($current[$id]) && $current[$id] === $state, 409, 'Nie można cofnąć tej zmiany, ponieważ harmonogram został później zmieniony. Odśwież widok.');
            }
            $delays = app(ProjectScheduleDelayService::class);
            $delays->withoutPropagation(function () use ($owner, $entry) {
                foreach ($entry['before'] as $id => $state) {
                    $task = $owner->tasks()->findOrFail($id);
                    unset($state['depends_on_task_id'], $state['is_milestone']); // Guard these values, never rewrite the dependency graph.
                    $task->forceFill($state);
                    // Preserve original completion dates and restore the whole dependency chain before recalculating it.
                    $task->save();
                    // Normal model events update linked tasks; only the completion timestamp must be restored exactly.
                    DB::table('tasks')->where('id', $id)->update(['completed_at' => $state['completed_at']]);
                }
            });
            $owner instanceof Project ? $delays->syncProject($owner->id) : $delays->syncAudit($owner->id);
        }, 3);
    }

    private function states(Project|Audit $owner): array
    {
        return $owner->tasks()->orderBy('id')->lockForUpdate()->get()->mapWithKeys(fn (Task $task) => [$task->id => [
            'start_date' => $task->start_date?->toDateString(), 'due_date' => $task->due_date?->toDateString(),
            'progress' => (int) $task->progress, 'status' => $task->status, 'project_position' => (int) $task->project_position,
            'schedule_dependency_anchor' => $task->schedule_dependency_anchor?->toDateString(),
            'schedule_dependency_shift' => (int) $task->schedule_dependency_shift,
            'schedule_completed_on' => $task->schedule_completed_on?->toDateString(),
            'completed_at' => $task->completed_at?->format('Y-m-d H:i:s'),
            'depends_on_task_id' => $task->depends_on_task_id, 'is_milestone' => (bool) $task->is_milestone,
        ]])->all();
    }
}
