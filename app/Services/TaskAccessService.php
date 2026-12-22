<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class TaskAccessService
{
    public function administrator(User $user): bool
    {
        return ! $user->hasAnyRole(['client_admin', 'client_user'])
            && ($user->hasAnyRole(['admin', 'superadmin']) || app(AuditorAccessService::class)->hasFullAccess($user));
    }

    public function canDelete(User $user, BoardTask|Task $task): bool
    {
        return ! $user->hasFullReadOnlyAccess() && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && (int) $task->created_by === $user->id
            && ! $task->project_id && ! $task->audit_id
            && (! ($task instanceof BoardTask) || (! $task->source_stage_id && ! $task->stage_task_id));
    }

    public function canArchive(User $user, BoardTask|Task $task): bool
    {
        return $task instanceof Task ? $user->can('archive', $task) : app(BoardAccessService::class)->changeStatus($user, $task);
    }

    public function scopeArchive(Builder $query, User $user): Builder
    {
        if ($this->administrator($user)) {
            return $query;
        }

        return $query->where(fn (Builder $related) => $related->where('created_by', $user->id)
            ->orWhere('assigned_to', $user->id)->orWhereHas('participants', fn ($people) => $people->whereKey($user->id)));
    }

    public function scopeWithArchiveVisibility(Builder|Relation $query, User $user): Builder
    {
        $query = $query instanceof Relation ? $query->getQuery() : $query;
        if ($this->administrator($user)) {
            return $query;
        }

        return $query->where(fn (Builder $state) => $state->whereNull('deleted_at')
            ->orWhere(fn (Builder $archived) => $this->scopeArchive($archived->whereNotNull('deleted_at'), $user)));
    }
}
