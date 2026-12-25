<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('system accounts are absent from user management data and HTML for every authorized manager', function (string $managerRole) {
    $manager = User::factory()->create(['name' => 'Osoba zarządzająca'])->assignRole(Role::findOrCreate($managerRole));
    $manager->givePermissionTo(Permission::findOrCreate('settings.users.view'), Permission::findOrCreate('settings.users.manage'));
    $system = User::factory()->create(['name' => 'Konto techniczne ukryte', 'email' => 'system-hidden@example.test'])->assignRole(Role::findOrCreate('superadmin'));
    $mixed = User::factory()->create(['name' => 'Konto systemowe z dwiema rolami', 'email' => 'system-mixed@example.test']);
    $mixed->assignRole(Role::findOrCreate('superadmin'), Role::findOrCreate('client_user'));
    $employee = User::factory()->create(['name' => 'Widoczny pracownik', 'email' => 'employee-visible@example.test'])->assignRole(Role::findOrCreate('auditor'));
    $this->actingAs($manager)->get(route('settings.users.index'))->assertOk()
        ->assertSee($employee->email)->assertDontSee($system->email)->assertDontSee($system->name)->assertDontSee($mixed->email)
        ->assertViewHas('allUsers', fn ($users) => $users->contains('id', $employee->id) && ! $users->contains('id', $system->id) && ! $users->contains('id', $mixed->id) && ($managerRole !== 'superadmin' || ! $users->contains('id', $manager->id)))
        ->assertViewHas('orphanUsers', fn ($users) => ! $users->contains('id', $mixed->id));
    expect(User::findOrFail($system->id)->hasRole('superadmin'))->toBeTrue()
        ->and(User::findOrFail($system->id)->is_active)->toBeTrue();
})->with(['admin', 'superadmin']);

test('permission access reports and archives also exclude system accounts without hiding ordinary administrators', function () {
    $manager = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $system = User::factory()->create(['email' => 'system-report-hidden@example.test'])->assignRole(Role::findOrCreate('superadmin'));
    $employee = User::factory()->create(['email' => 'visible-report@example.test'])->assignRole(Role::findOrCreate('admin'));
    $permission = Permission::findOrCreate('dashboard.view');
    $employee->givePermissionTo($permission);
    $this->actingAs($manager)->get(route('settings.users.permission-access', ['permissions' => ['dashboard.view']]))->assertOk()
        ->assertSee($employee->email)->assertDontSee($system->email)
        ->assertViewHas('rows', fn ($rows) => $rows->contains(fn ($row) => $row['user']->id === $employee->id) && ! $rows->contains(fn ($row) => $row['user']->id === $system->id));
    $employee->delete();
    $system->delete();
    $this->get(route('settings.archive.index'))->assertOk()->assertSee($employee->email)->assertDontSee($system->email)
        ->assertViewHas('archivedStaff', fn ($users) => ! $users->contains('id', $system->id));
    expect(User::withTrashed()->findOrFail($system->id)->trashed())->toBeTrue();
});

test('hiding the system account does not filter authentication or alter permissions and stored credentials', function () {
    $password = Hash::make('System-test-password!');
    $system = User::factory()->create(['password' => $password])->assignRole(Role::findOrCreate('superadmin'));
    expect(User::forUserDirectory()->whereKey($system->id)->exists())->toBeFalse()
        ->and(User::where('email', $system->email)->firstOrFail()->id)->toBe($system->id);
    $this->actingAs($system)->get(route('settings.users.index'))->assertOk()
        ->assertViewHas('allUsers', fn ($users) => ! $users->contains('id', $system->id));
    expect($system->fresh()->password)->toBe($password)->and($system->fresh()->hasRole('superadmin'))->toBeTrue();
});
