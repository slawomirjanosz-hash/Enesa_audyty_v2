<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ClientProjectAccess
{
    public function projects(User $user): Builder
    {
        $query = Project::query();
        if (! $user->hasAnyRole(['client_admin', 'client_user'])) {
            return $query->whereRaw('1=0');
        }

        return $query->whereIn('company_id', $user->companies()->clients()->active()->select('companies.id'))
            ->whereHas('members', fn ($members) => $members->whereKey($user->id));
    }
}
