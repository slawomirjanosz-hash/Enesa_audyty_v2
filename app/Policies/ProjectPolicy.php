<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Services\AuditorAccessService;

class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        if ($user->hasAnyRole(['client_admin', 'client_user'])) {
            return false;
        }

        return (app(AuditorAccessService::class)->hasFullViewAccess($user) || $user->can('projects.view'))
            && (
                app(AuditorAccessService::class)->hasFullViewAccess($user)
                || $project->manager_id === $user->id
                || $project->members()->whereKey($user->id)->exists()
            );
    }

    public function update(User $user, Project $project): bool
    {
        if ($user->hasAnyRole(['client_admin', 'client_user'])) {
            return false;
        }

        return app(AuditorAccessService::class)->hasFullAccess($user)
            || ($user->can('projects.edit') && (
                $project->manager_id === $user->id
                || $project->members()->whereKey($user->id)->exists()
            ));
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->hasRole('superadmin')
            || ($user->can('projects.delete') && $this->view($user, $project));
    }
}
