<?php

use App\Models\User;
use App\Services\UserPermissions;
use App\Support\RolePermissionCatalog;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function accessModeAccount(array $data = []): array
{
    return $data + ['name' => 'Test uprawnień', 'email' => 'modes@example.invalid', 'role' => 'auditor', 'password' => '', 'send_email' => '0'];
}

beforeEach(function () {
    foreach (RolePermissionCatalog::names() as $name) {
        Permission::findOrCreate($name);
    }
    foreach (['superadmin', 'auditor', 'auditor_senior'] as $name) {
        Role::findOrCreate($name);
    }
    $this->manager = User::factory()->create(['is_active' => true]);
    $this->manager->assignRole('superadmin');
    $this->actingAs($this->manager);
});

test('conflicting user grants are rejected before creating an account', function () {
    $this->post(route('settings.users.store'), accessModeAccount(['permissions_present' => '1', 'permissions' => ['system.full_access', 'system.full_read_only']]))
        ->assertSessionHasErrors('permissions');
    expect(User::where('email', 'modes@example.invalid')->exists())->toBeFalse();
});

test('each full access mode can be saved and a legacy conflicting account requires an explicit selection', function () {
    $target = User::factory()->create(['individual_permissions' => true, 'name' => 'Przed zmianą']);
    $target->assignRole('auditor');
    $target->givePermissionTo(['system.full_access', 'system.full_read_only']);
    $page = $this->get(route('settings.users.index'))->assertOk()->assertSee('data-permission-selection', false)->assertSee('permission-access-mode.js');
    if ($preview = getenv('ACCESS_MODE_PREVIEW')) {
        if (! is_dir($preview)) {
            mkdir($preview, 0700, true);
        }
        file_put_contents($preview.'/permissions.html', $page->getContent());
    }
    expect($target->fresh()->getAllPermissions()->pluck('name')->all())->toContain('system.full_access', 'system.full_read_only');
    $this->put(route('settings.users.update', $target), accessModeAccount(['email' => $target->email, 'name' => 'Nie zapisz',
        'permissions_present' => '1', 'permissions' => ['system.full_access', 'system.full_read_only']]))->assertSessionHasErrors('permissions');
    expect($target->fresh()->name)->toBe('Przed zmianą');
    foreach (['system.full_access', 'system.full_read_only'] as $mode) {
        $this->put(route('settings.users.update', $target), accessModeAccount(['email' => $target->email, 'permissions_present' => '1', 'permissions' => [$mode]]))->assertSessionHasNoErrors();
        $fresh = $target->fresh();
        expect($fresh->getAllPermissions()->pluck('name')->all())->toBe([$mode]);
        expect($fresh->hasFullReadOnlyAccess())->toBe($mode === 'system.full_read_only');
    }
});

test('a legacy conflicting role cannot initialize a new account without an explicit valid choice', function () {
    Role::findByName('auditor')->syncPermissions(['system.full_access', 'system.full_read_only']);
    $this->post(route('settings.users.store'), accessModeAccount())->assertSessionHasErrors('permissions');
    expect(User::where('email', 'modes@example.invalid')->exists())->toBeFalse();
    $this->post(route('settings.users.store'), accessModeAccount(['permissions_present' => '1', 'permissions' => ['system.full_read_only']]))->assertSessionHasNoErrors();
    expect(User::where('email', 'modes@example.invalid')->firstOrFail()->getAllPermissions()->pluck('name')->all())->toBe(['system.full_read_only']);
});

test('role create and update reject both modes without changing the saved role or its users', function () {
    $both = ['system.full_access', 'system.full_read_only'];
    $this->post(route('settings.roles.store'), ['name' => 'Conflicting Role', 'display_name' => 'Konflikt', 'permissions' => $both])->assertSessionHasErrors('permissions');
    expect(Role::where('name', 'Conflicting Role')->exists())->toBeFalse();
    $role = Role::findByName('auditor');
    $role->syncPermissions(['dashboard.view']);
    $target = User::factory()->create();
    $target->assignRole($role);
    $this->put(route('settings.roles.update', $role), ['display_name' => 'Nie zapisuj', 'permissions' => $both])->assertSessionHasErrors('permissions');
    expect($role->fresh()->display_name)->not->toBe('Nie zapisuj');
    expect($target->fresh()->getAllPermissions()->pluck('name')->all())->toBe(['dashboard.view']);
    $this->put(route('settings.roles.update', $role), ['display_name' => 'Odczyt', 'permissions' => ['system.full_read_only']])->assertSessionHasNoErrors();
    expect($role->fresh()->permissions->pluck('name')->all())->toBe(['system.full_read_only']);
    expect($target->fresh()->getAllPermissions()->pluck('name')->all())->toBe(['dashboard.view']);
});

test('empty role selections grant no permissions and the protected superadmin template excludes read only mode', function () {
    $this->post(route('settings.roles.store'), ['name' => 'Empty Role', 'display_name' => 'Pusta rola', 'permissions' => []])->assertSessionHasNoErrors();
    expect(Role::findByName('Empty Role')->permissions)->toBeEmpty();
    $role = Role::findByName('superadmin');
    $role->givePermissionTo(['system.full_access', 'system.full_read_only']);
    $this->put(route('settings.roles.update', $role), ['display_name' => 'Super Admin', 'permissions' => ['system.full_access']])->assertSessionHasNoErrors();
    expect($role->fresh()->permissions->pluck('name')->all())->toContain('system.full_access')->not->toContain('system.full_read_only');
});

test('preserved rights outside a managers scope cannot introduce a conflicting access mode', function () {
    $manager = User::factory()->create(['individual_permissions' => true]);
    $manager->assignRole('auditor_senior');
    $manager->givePermissionTo('system.full_access');
    $target = User::factory()->create(['individual_permissions' => true]);
    $target->assignRole('auditor');
    $target->givePermissionTo('system.full_read_only');
    expect(fn () => app(UserPermissions::class)->apply($target, $manager, ['system.full_access']))->toThrow(ValidationException::class);
    expect($target->fresh()->getAllPermissions()->pluck('name')->all())->toBe(['system.full_read_only']);
});
