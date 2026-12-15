<?php

namespace App\Services;

use App\Http\Controllers\BoardCollaborationController;
use App\Models\ActivityLog;
use App\Models\BoardTask;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class TaskParticipantService
{
    /** The caller must hold the task row lock and save the task in its transaction. */
    public function sync(BoardTask|Task $task, array $selected, User $actor): void
    {
        $before = $task->participants()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
        $selected = array_values(array_unique(array_diff(array_map('intval', $selected), [(int) $task->assigned_to])));
        if (array_diff($before, $selected) === [] && array_diff($selected, $before) === []) {
            return;
        }
        $completion = app(TaskCompletionService::class);
        abort_unless($completion->canManagePeople($task, $actor), 403, 'Tylko osoba zlecająca lub superadministrator może zmieniać uczestników zadania.');
        $added = array_diff($selected, $before);
        if (array_diff($added, BoardCollaborationController::candidates($task)->pluck('id')->all())) {
            throw ValidationException::withMessages(['participants' => 'Wybierz aktywne osoby mające dostęp do tego modułu i zespołu.']);
        }
        $task->participants()->sync($selected);
        $completion->participantsChanged($task);
        ActivityLog::create([
            'user_id' => $actor->id, 'action' => 'updated', 'auditable_type' => $task::class, 'auditable_id' => $task->id,
            'subject_label' => 'Uczestnicy zadania: '.$task->title,
            'changes' => ['participants' => ['old' => $before, 'new' => $selected]],
        ]);
    }
}
