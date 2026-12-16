<?php

use App\Models\CompanySettings;
use App\Models\InternalApplication;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function internalApplicationUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($role));

    return $user;
}

test('administrator can upload rename replace run and delete an HTML application', function () {
    $this->actingAs(internalApplicationUser('superadmin'));
    $html = '<!doctype html><title>IRP</title><script>window.result = 42;</script><input value="temporary">';
    $this->post(route('internal-applications.store'), [
        'name' => 'IRP', 'html_file' => UploadedFile::fake()->createWithContent('irp.html', $html),
    ])->assertRedirect(route('internal-applications.index'));
    $application = InternalApplication::firstOrFail();
    expect($application->html_content)->toBe($html);
    $this->get(route('internal-applications.index'))->assertOk()->assertSee('IRP')->assertSee('internal-applications-navigation');
    $this->get(route('internal-applications.show', $application))->assertOk()
        ->assertSee('sandbox="allow-scripts allow-downloads allow-modals"', false)
        ->assertSee('srcdoc="'.e($html), false)
        ->assertSee('js/internal-application-state-client.js')
        ->assertSee('data-state-key="enesa:internal-application:v1:'.auth()->id().':'.$application->id.'"', false)->assertDontSee('allow-same-origin');
    $this->put(route('internal-applications.update', $application), ['name' => 'Nowa nazwa'])->assertRedirect();
    expect($application->fresh()->html_content)->toBe($html);
    $this->put(route('internal-applications.update', $application), [
        'name' => 'Nowa nazwa', 'html_file' => UploadedFile::fake()->createWithContent('new.htm', '<h1>Nowa wersja</h1>'),
    ])->assertRedirect();
    expect($application->fresh()->html_content)->toBe('<h1>Nowa wersja</h1>');
    $this->delete(route('internal-applications.destroy', $application))->assertRedirect();
    $this->get(route('internal-applications.show', $application))->assertNotFound();
    $this->assertDatabaseCount('internal_applications', 0);
});

test('explicit view permission allows use but never changes to the shared library', function () {
    $application = InternalApplication::create(['name' => 'IRP', 'original_filename' => 'irp.html', 'html_content' => '<h1>IRP</h1>', 'size' => 12]);
    $viewer = internalApplicationUser('auditor');
    $viewer->givePermissionTo(Permission::findOrCreate('internal_applications.view'));
    $this->actingAs($viewer);
    $this->get(route('internal-applications.index'))->assertOk()->assertDontSee('Dodaj aplikację');
    $this->get(route('internal-applications.show', $application))->assertOk();
    $this->post(route('internal-applications.store'), ['name' => 'Forbidden'])->assertForbidden();
    $this->put(route('internal-applications.update', $application), ['name' => 'Forbidden'])->assertForbidden();
    $this->delete(route('internal-applications.destroy', $application))->assertForbidden();
    expect($application->fresh()->name)->toBe('IRP');
});

test('guests and client accounts cannot access internal applications', function () {
    $application = InternalApplication::create(['name' => 'Secret', 'original_filename' => 'secret.html', 'html_content' => '<h1>Secret</h1>', 'size' => 15]);
    $this->get(route('internal-applications.index'))->assertRedirect();
    $this->get(route('internal-applications.show', $application))->assertRedirect();
    foreach (['client_user', 'client_admin'] as $role) {
        $client = internalApplicationUser($role);
        $client->givePermissionTo(['internal_applications.view', 'internal_applications.manage']);
        $this->actingAs($client);
        $this->get(route('internal-applications.index'))->assertForbidden();
        $this->get(route('internal-applications.show', $application))->assertForbidden();
        $this->post(route('internal-applications.store'))->assertForbidden();
        $this->delete(route('internal-applications.destroy', $application))->assertForbidden();
    }
});

test('invalid files and oversized uploads are rejected', function () {
    $this->actingAs(internalApplicationUser('superadmin'));
    foreach ([UploadedFile::fake()->createWithContent('bad.php', '<?php echo 1;'), UploadedFile::fake()->create('huge.html', 2049, 'text/html'), UploadedFile::fake()->createWithContent('bad.html', "<html>\0</html>")] as $file) {
        $this->post(route('internal-applications.store'), ['name' => 'Invalid', 'html_file' => $file])->assertSessionHasErrors('html_file');
    }
    $this->assertDatabaseCount('internal_applications', 0);
});

test('explicit management permission includes use while read only access still prevents changes', function () {
    $user = internalApplicationUser('auditor');
    $user->givePermissionTo(Permission::findOrCreate('internal_applications.manage'));
    $this->actingAs($user);
    $this->post(route('internal-applications.store'), ['name' => 'IRP', 'html_file' => UploadedFile::fake()->createWithContent('irp.html', '<h1>IRP</h1>')])->assertRedirect();
    $application = InternalApplication::firstOrFail();
    $user->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->get(route('internal-applications.index'))->assertOk()->assertDontSee('Dodaj aplikację');
    $this->delete(route('internal-applications.destroy', $application))->assertForbidden();
    $this->assertDatabaseCount('internal_applications', 1);
});

test('internal applications follow my profile and administrator role always exposes upload controls', function () {
    $user = internalApplicationUser('admin');
    $user->givePermissionTo(Permission::findOrCreate('system.full_access'));
    $this->actingAs($user);
    $this->get(route('internal-applications.index'))->assertOk()
        ->assertSeeInOrder(['Mój profil', 'Aplikacje wewnętrzne'])
        ->assertSee('Wgraj HTML')->assertSee('Wybierz plik');
    $this->post(route('internal-applications.store'), [
        'name' => 'Narzędzie HTML', 'html_file' => UploadedFile::fake()->createWithContent('tool.html', '<h1>Narzędzie</h1>'),
    ])->assertRedirect();
    $application = InternalApplication::firstOrFail();
    $this->get(route('internal-applications.index'))->assertOk()->assertSee('Dodaj aplikację z pliku HTML');
    $this->get(route('internal-applications.show', $application))->assertOk()->assertSee('Wgraj HTML')->assertSee('Zarządzaj aplikacjami');
    $user->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->get(route('internal-applications.index'))->assertOk()->assertDontSee('Wgraj HTML');
    $this->post(route('internal-applications.store'))->assertForbidden();
});

test('ordinary accounts have no default menu or direct access even with broad legacy grants', function (string $role, ?string $broadPermission) {
    $application = InternalApplication::create(['name' => 'Niedostępny HTML', 'original_filename' => 'private.html', 'html_content' => '<h1>Dane prywatne</h1>', 'size' => 20]);
    $user = internalApplicationUser($role);
    if ($broadPermission) {
        $user->givePermissionTo(Permission::findOrCreate($broadPermission));
    }
    expect(InternalApplication::canView($user))->toBeFalse()->and(InternalApplication::canManage($user))->toBeFalse();
    $this->actingAs($user);
    $this->get(route('profile.edit'))->assertOk()->assertDontSee('internal-applications-navigation');
    $this->get(route('internal-applications.index'))->assertForbidden();
    $this->get(route('internal-applications.show', $application))->assertForbidden()->assertDontSee('Dane prywatne');
    $this->post(route('internal-applications.store'))->assertForbidden();
    $this->put(route('internal-applications.update', $application), ['name' => 'Naruszenie'])->assertForbidden();
    $this->delete(route('internal-applications.destroy', $application))->assertForbidden();
    expect($application->fresh()->name)->toBe('Niedostępny HTML');
})->with([
    ['auditor', null], ['auditor_senior', null], ['employee_custom', null],
    ['auditor', 'system.full_access'], ['auditor', 'settings.company.manage'], ['auditor', 'system.full_read_only'],
]);

test('admin individual accounts keep full application access without individual grants', function () {
    $user = internalApplicationUser('admin');
    $user->forceFill(['individual_permissions' => true])->save();
    $user->syncPermissions([]);
    expect(InternalApplication::canView($user))->toBeTrue()->and(InternalApplication::canManage($user))->toBeTrue();
    $this->actingAs($user)->post(route('internal-applications.store'), ['name' => 'Admin HTML', 'html_file' => UploadedFile::fake()->createWithContent('admin.html', '<h1>Test</h1>')])->assertRedirect();
    $application = InternalApplication::firstOrFail();
    $this->put(route('internal-applications.update', $application), ['name' => 'Zmienione'])->assertRedirect();
    $this->delete(route('internal-applications.destroy', $application))->assertRedirect();
});

test('the initialization migration resets only application access and retains admin snapshots', function () {
    $employee = internalApplicationUser('auditor_senior');
    $employee->givePermissionTo(['internal_applications.view', 'internal_applications.manage', 'system.full_access']);
    Role::findByName('auditor_senior')->givePermissionTo(['internal_applications.view', 'internal_applications.manage']);
    $admin = internalApplicationUser('admin');
    $admin->forceFill(['individual_permissions' => true])->save();
    $admin->syncPermissions([]);
    $migration = require database_path('migrations/2026_12_16_120000_register_internal_application_permissions.php');
    $migration->up();
    $employee = $employee->fresh();
    expect(InternalApplication::canView($employee))->toBeFalse()->and(InternalApplication::canManage($employee))->toBeFalse();
    expect($employee->getAllPermissions()->pluck('name')->all())->toContain('system.full_access')->not->toContain('internal_applications.view', 'internal_applications.manage');
    expect($admin->fresh()->permissions->pluck('name')->all())->toContain('internal_applications.view', 'internal_applications.manage');
    expect(Role::findByName('auditor_senior')->permissions->pluck('name')->all())->not->toContain('internal_applications.view', 'internal_applications.manage');
});

test('user settings can explicitly grant use then management then disable applications', function () {
    CompanySettings::create(['name' => 'Test ustawień', 'enabled_modules' => ['dashboard']]);
    $manager = internalApplicationUser('superadmin');
    $employee = internalApplicationUser('auditor');
    $this->actingAs($manager)->get(route('settings.users.index'))->assertOk()->assertSee('Przeglądanie i używanie aplikacji wewnętrznych')->assertSee('Zarządzanie aplikacjami wewnętrznymi');
    $this->get(route('settings.roles.index'))->assertOk()->assertSee('internal_applications.view')->assertSee('internal_applications.manage');
    $payload = ['name' => $employee->name, 'email' => $employee->email, 'role' => 'auditor', 'password' => '', 'send_email' => '0', 'permissions_present' => '1'];
    foreach ([['internal_applications.view'], ['internal_applications.manage'], []] as $selected) {
        $this->put(route('settings.users.update', $employee), $payload + ['permissions' => $selected])->assertSessionHasNoErrors();
        $fresh = $employee->fresh();
        expect(InternalApplication::canView($fresh))->toBe($selected !== [])
            ->and(InternalApplication::canManage($fresh))->toBe(in_array('internal_applications.manage', $selected, true));
    }
});

test('access reporting uses explicit internal application rights instead of global overrides', function () {
    $manager = internalApplicationUser('superadmin');
    $full = internalApplicationUser('auditor');
    $full->givePermissionTo('system.full_access');
    $viewer = internalApplicationUser('auditor');
    $viewer->givePermissionTo('internal_applications.view');
    $this->actingAs($manager)->get(route('settings.users.permission-access', ['permissions' => ['internal_applications.view']]))->assertOk()
        ->assertViewHas('rows', fn ($rows) => $rows->pluck('user.id')->contains($viewer->id) && ! $rows->pluck('user.id')->contains($full->id));
    $this->get(route('settings.users.permission-access', ['permissions' => ['internal_applications.manage']]))->assertOk()
        ->assertViewHas('rows', fn ($rows) => ! $rows->pluck('user.id')->contains($viewer->id) && ! $rows->pluck('user.id')->contains($full->id));
});
