<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\TaskCompletionService;

class TaskPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return ! in_array($ability, ['update', 'delete', 'archive', 'changeStatus'], true) && app(AuditorAccessService::class)->hasFullAccess($user) ? true : null;
    }

    public function view(User $user, Task $task): bool
    {
        return $task->company_id !== null
            && app(AuditorAccessService::class)->canViewCompany($user, $task->company_id, 'can_view_dashboard');
    }

    public function update(User $user, Task $task): bool
    {
        return app(TaskCompletionService::class)->canEditContent($task, $user) && $this->canWorkWithTasks($user);
    }

    public function changeStatus(User $user, Task $task): bool
    {
        return ! $user->hasFullReadOnlyAccess() && ! $user->hasAnyRole(['client_admin', 'client_user']) && $this->canWorkWithTasks($user)
            && (app(TaskCompletionService::class)->canEditContent($task, $user) || (int) $task->assigned_to === $user->id || $task->participants->contains('id', $user->id));
    }

    private function canWorkWithTasks(User $user): bool
    {
        return app(AuditorAccessService::class)->hasFullAccess($user) || $user->canAny(['crm.tasks.team.manage', 'crm.tasks.own.manage']);
    }

    public function archive(User $user, Task $task): bool
    {
        return $this->changeStatus($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return $this->archive($user, $task);
    }
}
