<?php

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
        ->assertSee('srcdoc="'.e($html).'"', false)->assertDontSee('allow-same-origin');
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

test('staff may run applications but cannot change the shared library', function () {
    $application = InternalApplication::create(['name' => 'IRP', 'original_filename' => 'irp.html', 'html_content' => '<h1>IRP</h1>', 'size' => 12]);
    $this->actingAs(internalApplicationUser('auditor'));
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
        $this->actingAs(internalApplicationUser($role));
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

test('company administrator can manage applications while read only access prevents changes', function () {
    $user = internalApplicationUser('auditor');
    $user->givePermissionTo(Permission::findOrCreate('settings.company.manage'));
    $this->actingAs($user);
    $this->post(route('internal-applications.store'), ['name' => 'IRP', 'html_file' => UploadedFile::fake()->createWithContent('irp.html', '<h1>IRP</h1>')])->assertRedirect();
    $application = InternalApplication::firstOrFail();
    $user->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->get(route('internal-applications.index'))->assertOk()->assertDontSee('Dodaj aplikację');
    $this->delete(route('internal-applications.destroy', $application))->assertForbidden();
    $this->assertDatabaseCount('internal_applications', 1);
});

test('internal applications follow my profile and expose upload controls to operational administrators', function () {
    $user = internalApplicationUser('auditor');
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
