<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::transaction(function (): void {
            $permissions = collect(['internal_applications.view', 'internal_applications.manage'])
                ->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

            // Fresh installs seed the current catalog in older migrations. Reset
            // only these new grants so staff start with this module disabled.
            foreach (['role_has_permissions', 'model_has_permissions'] as $table) {
                DB::table(config('permission.table_names.'.$table))
                    ->whereIn('permission_id', $permissions->pluck('id'))->delete();
            }
            foreach (['superadmin', 'admin'] as $name) {
                Role::findOrCreate($name, 'web')->givePermissionTo($permissions);
            }
            // Individual permission snapshots do not inherit later role grants.
            User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['superadmin', 'admin']))
                ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['client_admin', 'client_user']))
                ->each(fn (User $user) => $user->givePermissionTo($permissions));
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Do not restore the former unrestricted staff access during rollback.
    }
};
