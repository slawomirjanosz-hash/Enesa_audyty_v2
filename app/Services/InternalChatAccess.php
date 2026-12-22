<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\InternalConversation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class InternalChatAccess
{
    public function eligible(?User $user): bool
    {
        return $user && $user->is_active && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && $user->getRoleNames()->isNotEmpty();
    }

    public function users(): Builder
    {
        return User::where('is_active', true)->whereHas('roles')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['client_admin', 'client_user']));
    }

    public function task(User $user, string $kind, int $id): BoardTask|Task|null
    {
        if ($kind === 'board') {
            $task = app(TaskAccessService::class)->scopeWithArchiveVisibility(BoardTask::withTrashed(), $user)->find($id);
            if (! $task || $task->isCalendarEntry()) {
                return null;
            }
            $owner = $task->project ?? $task->audit;

            return $owner && app(BoardAccessService::class)->view($user, $owner) ? $task : null;
        }
        if ($kind === 'crm') {
            return app(TaskAccessService::class)->scopeWithArchiveVisibility(app(PersonalBoardService::class)->crm($user)->withTrashed(), $user)->find($id);
        }

        return null;
    }

    public function visible(InternalConversation $conversation, User $user): bool
    {
        return $this->eligible($user)
            && in_array($user->id, [(int) $conversation->first_user_id, (int) $conversation->second_user_id], true)
            && ($conversation->context_kind === 'direct' || $this->task($user, $conversation->context_kind, (int) $conversation->context_id));
    }

    public function context(InternalConversation $conversation, User $user): ?array
    {
        $task = $this->task($user, $conversation->context_kind, (int) $conversation->context_id);
        if (! $task) {
            return null;
        }
        $url = $task instanceof Task ? route('crm.index', ['tab' => $task->trashed() ? 'trash' : 'tasks'])
            : route($task->project_id ? 'projects.show' : 'audits.show', [$task->project_id ?: $task->audit_id, 'tab' => 'tasks', ...($task->trashed() ? ['board_archive' => 1] : [])]);

        return ['title' => $task->title, 'url' => $url.'#'.($task instanceof Task ? 'crm-task-' : 'board-task-').$task->id];
    }
}
