<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;

class OrderAccess
{
    public function allowed(User $user, string $permission = 'orders.view'): bool
    {
        if (! $user->getRoleNames()->contains(fn ($r) => ! in_array($r, ['client_admin', 'client_user'], true))) {
            return false;
        }

        return $user->hasRole('superadmin') || $user->can('system.full_access') || $user->can($permission);
    }

    public function configureMailboxes(User $user): bool
    {
        return $user->hasRole('superadmin');
    }

    public function manageMailRules(User $user): bool
    {
        return ! $user->hasFullReadOnlyAccess() && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && $user->hasAnyRole(['superadmin', 'admin']) && $this->allowed($user);
    }

    public function receiveMail(User $user): bool
    {
        return ! $user->hasFullReadOnlyAccess() && $this->allowed($user)
            && ($this->manageMailRules($user) || $this->allowed($user, 'orders.settings'));
    }

    public function team(User $user): bool
    {
        return $this->allowed($user, 'orders.team.view');
    }

    public function view(User $user, LegalOrder $order): bool
    {
        return $this->allowed($user) && ($this->team($user) || $order->owner_id === $user->id || $order->members()->where('users.id', $user->id)->exists());
    }

    public function manage(User $user, LegalOrder $order): bool
    {
        return $this->view($user, $order) && ($order->owner_id === $user->id || $this->allowed($user, 'orders.manage'));
    }

    public function authorize(User $user, LegalOrder $order): void
    {
        abort_unless($this->view($user, $order), 404);
    }

    public function workers()
    {
        return User::query()->where('is_active', true)->whereHas('roles', fn ($q) => $q->whereNotIn('name', ['client_admin', 'client_user']))
            ->orderBy('name')->get()->filter(fn ($u) => $this->allowed($u))->values();
    }
}
