<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\Task;
use App\Models\User;

class TaskCompletionService
{
    public function canManagePeople(BoardTask|Task $task, User $actor): bool
    {
        return $this->canEditContent($task, $actor);
    }

    public function canEditContent(BoardTask|Task $task, User $actor): bool
    {
        return ! $actor->hasAnyRole(['client_admin', 'client_user']) && ! $actor->hasFullReadOnlyAccess()
            && ($actor->hasRole('superadmin') || (int) $task->created_by === $actor->id);
    }

    public function assertStageContentEditable(Task $task, User $actor): void
    {
        $recipient = (int) $task->assigned_to === $actor->id || $task->participants()->whereKey($actor->id)->exists()
            || ($task->scheduleCard && $task->scheduleCard->assignedToUser($actor->id));
        abort_if($recipient && ! $this->canEditContent($task, $actor), 403, 'Wykonawca może przeglądać zadanie i zmieniać tylko swój status.');
    }

    public function confirmFor(BoardTask|Task $task, int $personId, bool $done, User $actor): void
    {
        $people = $this->people($task);
        abort_unless(in_array($personId, $people, true), 422, 'Ta osoba nie jest uczestnikiem zadania.');
        abort_unless($personId === $actor->id || $this->canManagePeople($task, $actor), 403, 'Możesz zmieniać tylko własne potwierdzenie.');
        $confirmed = array_intersect_key($task->completion_confirmations ?? [], array_flip($people));
        if ($done) {
            $confirmed[$personId] = now()->toIso8601String();
        } else {
            unset($confirmed[$personId]);
        }
        $task->completion_confirmations = $confirmed;
        $task->status = ! array_diff($people, array_keys($confirmed)) ? 'done' : 'in_progress';
    }

    public function people(BoardTask|Task $task): array
    {
        return $task->participants->pluck('id')->push($task->assigned_to)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function complete(BoardTask|Task $task): bool
    {
        $people = $this->people($task);

        return $task->status === 'done' && (count($people) < 2 || ! array_diff($people, array_keys($task->completion_confirmations ?? [])));
    }

    // Call under the task's row lock, including edits submitted outside the board.
    public function apply(BoardTask|Task $task, array $data, User $actor): void
    {
        $before = $task->status;
        $shared = count($this->people($task)) > 1;
        $task->fill($data);
        $people = $this->people($task);
        $confirmed = array_intersect_key($task->completion_confirmations ?? [], array_flip($people));
        if ($task->isDirty('assigned_to')) {
            abort_if($shared && ! $this->canManagePeople($task, $actor), 403, 'Tylko osoba zlecająca lub superadministrator może zmieniać wykonawców wspólnego zadania.');
            $confirmed = [];
        }
        if (($data['status'] ?? null) === 'done' && ($before !== 'done' || $task->isDirty('assigned_to'))) {
            if (count($people) > 1) {
                abort_unless(in_array($actor->id, $people, true), 403, 'Każdy wykonawca musi potwierdzić własne wykonanie zadania.');
                $confirmed[$actor->id] = now()->toIso8601String();
            }
        } elseif (isset($data['status']) && $data['status'] !== 'done') {
            if ($shared && ! $this->canManagePeople($task, $actor)) {
                abort_unless(in_array($actor->id, $people, true), 403, 'Możesz zmieniać tylko własne potwierdzenie.');
                unset($confirmed[$actor->id]);
                if ($confirmed) {
                    $task->status = 'in_progress';
                }
            } elseif ($data['status'] !== $before) {
                $confirmed = [];
            }
        }
        $task->completion_confirmations = $confirmed;
        if ($task->status === 'done' && count($people) > 1 && array_diff($people, array_keys($confirmed))) {
            $task->status = 'in_progress';
        }
    }

    public function participantsChanged(BoardTask|Task $task): void
    {
        $task->unsetRelation('participants');
        $people = $this->people($task);
        $task->completion_confirmations = array_intersect_key($task->completion_confirmations ?? [], array_flip($people));
        if ($task->status === 'done' && ! $this->complete($task)) {
            $task->status = 'in_progress';
        } elseif ($task->status === 'in_progress' && $task->completion_confirmations && ! array_diff($people, array_keys($task->completion_confirmations))) {
            $task->status = 'done';
        }
    }
}
