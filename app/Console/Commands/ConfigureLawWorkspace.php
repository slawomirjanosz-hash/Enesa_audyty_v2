<?php

namespace App\Console\Commands;

use App\Models\CompanySettings;
use App\Support\RolePermissionCatalog;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ConfigureLawWorkspace extends Command
{
    protected $signature = 'orders:configure {--name=Kancelaria prawna}';

    protected $description = 'Konfiguruje profil kancelarii w bieżącej instalacji, bez usuwania danych innych modułów';

    public function handle(): int
    {
        foreach (RolePermissionCatalog::names() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('lawyer', 'web');
        $role->forceFill(['display_name' => 'Prawnik'])->save();
        if ($role->wasRecentlyCreated) {
            $role->syncPermissions(['dashboard.view', 'orders.view', 'orders.create']);
        }
        $settings = CompanySettings::firstOrNew();
        if (! $settings->exists) {
            $settings->name = $this->option('name');
        }
        if ($settings->enabled_modules === null) {
            $settings->enabled_modules = ['dashboard', 'orders'];
        }
        if (! $settings->exists) {
            $settings->welcome_page_mode = 'login_only';
        }
        $settings->save();
        $this->info('Profil kancelarii jest gotowy. Zachowano zapisany wybór modułów, role i konta użytkowników.');

        return self::SUCCESS;
    }
}
