<?php

use App\Models\User;
use Spatie\Permission\Models\Role;

test('user managers can create edit and clear a job title without losing it on partial updates', function () {
    $manager = User::factory()->create();
    $manager->assignRole(Role::findOrCreate('superadmin'));
    Role::findOrCreate('auditor');
    $this->actingAs($manager);
    $data = ['name' => 'Jan Kowalski', 'email' => 'job-title@example.test', 'role' => 'auditor', 'password' => 'ValidPassword123!', 'job_title' => 'Kierownik projektu'];
    $this->post(route('settings.users.store'), $data)->assertSessionHasNoErrors();
    $user = User::where('email', $data['email'])->firstOrFail();
    expect($user->job_title)->toBe('Kierownik projektu');
    unset($data['password']);
    $this->get(route('settings.users.index'))->assertOk()->assertSee('id="add_job_title"', false)->assertSee('id="edit_job_title"', false)->assertSee('Kierownik projektu');
    $data['job_title'] = 'Dyrektor techniczny';
    $this->put(route('settings.users.update', $user), $data)->assertSessionHasNoErrors();
    expect($user->fresh()->job_title)->toBe('Dyrektor techniczny');
    unset($data['job_title']);
    $this->put(route('settings.users.update', $user), $data)->assertSessionHasNoErrors();
    expect($user->fresh()->job_title)->toBe('Dyrektor techniczny');
    $this->put(route('settings.users.update', $user), $data + ['job_title' => str_repeat('a', 151)])->assertSessionHasErrors('job_title');
    expect($user->fresh()->job_title)->toBe('Dyrektor techniczny');
    $this->put(route('settings.users.update', $user), $data + ['job_title' => ''])->assertSessionHasNoErrors();
    expect($user->fresh()->job_title)->toBeNull();
    $this->actingAs($user->fresh())->put(route('settings.users.update', $manager), $data + ['job_title' => 'Nieuprawniona zmiana'])->assertForbidden();
});

test('users including superadmins can set their own offer job title through their profile', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('id="job_title"', false);
    $data = ['name' => $user->name, 'email' => $user->email, 'job_title' => 'Dyrektor R&D'];
    $this->patch(route('profile.update'), $data)->assertSessionHasNoErrors();
    expect($user->fresh()->job_title)->toBe('Dyrektor R&D');
    $this->patch(route('profile.update'), array_merge($data, ['job_title' => str_repeat('a', 151)]))->assertSessionHasErrors('job_title');
    expect($user->fresh()->job_title)->toBe('Dyrektor R&D');
});
