<?php

use App\Mail\ClientAccepted;
use App\Mail\NewClientUser;
use App\Mail\TaskAssigned;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['superadmin', 'admin', 'client_admin', 'client_user'] as $role) {
        Role::findOrCreate($role);
    }
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.from.address' => 'system@example.test']);
});

test('accepting a client sends mail only after explicit confirmation', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $firstCompany = Company::create(['name' => 'Klient bez maila', 'status' => 'pending']);
    $firstClient = User::factory()->create();
    $firstClient->assignRole('client_admin');
    $firstCompany->users()->attach($firstClient, ['is_admin' => true]);

    $this->actingAs($admin)->post(route('companies.accept', $firstCompany))
        ->assertSessionHas('success');

    Mail::assertNothingSent();
    expect($firstCompany->refresh()->status)->toBe('active');

    $secondCompany = Company::create(['name' => 'Klient z mailem', 'status' => 'pending']);
    $secondClient = User::factory()->create();
    $secondClient->assignRole('client_admin');
    $secondCompany->users()->attach($secondClient, ['is_admin' => true]);

    $this->actingAs($admin)->post(route('companies.accept', $secondCompany), ['send_email' => '1'])
        ->assertSessionHas('success');

    Mail::assertSent(ClientAccepted::class, fn (ClientAccepted $mail) => $mail->hasTo($secondClient->email));
});

test('staff sends client welcome mail only after an explicit choice', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $company = Company::create(['name' => 'Firma testowa', 'status' => 'active']);

    $this->actingAs($admin)->post(route('companies.users.store', $company), [
        'first_name' => 'Jan', 'last_name' => 'Bezmailowy', 'email' => 'jan-no-mail@example.test',
        'role' => 'client_user', 'password' => 'Bezpieczne123!', 'send_email' => '0',
    ])->assertSessionHas('success');

    Mail::assertNotSent(NewClientUser::class);

    $this->actingAs($admin)->post(route('companies.users.store', $company), [
        'first_name' => 'Anna', 'last_name' => 'Mailowa', 'email' => 'anna-mail@example.test',
        'role' => 'client_user', 'password' => 'Bezpieczne123!', 'send_email' => '1',
    ])->assertSessionHas('success');

    Mail::assertSent(NewClientUser::class, fn (NewClientUser $mail) => $mail->hasTo('anna-mail@example.test'));
});

test('company card emails matching manual or generated credentials after confirmation', function (?string $password) {
    $admin = User::factory()->create()->assignRole('admin');
    $company = Company::create(['name' => 'Klient testowy', 'status' => 'active']);
    $data = ['first_name' => 'Anna', 'last_name' => 'Nowa', 'email' => 'nowy-profil@example.test', 'role' => 'client_user', 'send_email' => '1'];
    if ($password !== null) {
        $data['password'] = $password;
    }
    $this->actingAs($admin)->post(route('companies.users.store', $company), $data)
        ->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionMissing('new_client_credentials');
    $user = User::where('email', $data['email'])->firstOrFail();
    expect($company->users()->whereKey($user->id)->exists())->toBeTrue();
    Mail::assertSent(NewClientUser::class, function ($mail) use ($user, $password) {
        expect($mail->passwordSetupUrl)->toContain('/reset-password/');
        expect(property_exists($mail, 'temporaryPassword'))->toBeFalse();
        if ($password !== null) {
            expect(Hash::check($password, $user->password))->toBeTrue();
            expect($mail->render())->not->toContain($password);
        }
        expect($mail->render())->toContain('Twój profil został utworzony', 'nowy-profil@example.test', route('login'));

        return $mail->hasTo($user->email);
    });
    $this->post(route('companies.users.store', $company), $data)->assertSessionHasErrors('email');
    Mail::assertSent(NewClientUser::class, 1);
})->with([null, 'TestoweHaslo123!']);

test('generated client credentials appear once and no mail is sent without confirmation', function (?string $choice) {
    $admin = User::factory()->create()->assignRole('admin');
    $company = Company::create(['name' => 'Firma bez wysyłki', 'status' => 'active']);
    $data = ['first_name' => 'Jan', 'last_name' => 'Nowy', 'email' => 'bez-maila@example.test', 'role' => 'client_user'];
    if ($choice !== null) {
        $data['send_email'] = $choice;
    }
    $this->actingAs($admin)->post(route('companies.users.store', $company), $data)->assertSessionHas('new_client_credentials');
    $credentials = session('new_client_credentials');
    expect(Hash::check($credentials['password'], User::where('email', $credentials['login'])->firstOrFail()->password))->toBeTrue();
    $html = $this->get(route('companies.show', $company))->assertOk()->assertSee($credentials['password'])->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//form[@id="userCreateForm"]//input[@name="send_email" and @type="hidden" and @value="0"]')->length)->toBe(1)
        ->and($xpath->query('//dialog[@id="create-user-mail-dialog"]//button[@data-create-user-mail]')->length)->toBe(2)
        ->and($xpath->query('//button[@data-generate-password="user-password"]')->length)->toBe(1);
    $this->get(route('companies.show', $company))->assertOk()->assertDontSee($credentials['password']);
    Mail::assertNothingSent();
    if (getenv('CLIENT_ACCOUNT_QA')) {
        @mkdir(storage_path('app/client-account-preview'), 0777, true);
        file_put_contents(storage_path('app/client-account-preview/company.html'), $html);
    }
})->with([null, '0']);

test('company card mail failure retains the account and hides provider details', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $company = Company::create(['name' => 'Firma transportu', 'status' => 'active']);
    Log::spy();
    Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('provider secret body'));
    $this->actingAs($admin)->post(route('companies.users.store', $company), [
        'first_name' => 'Jan', 'last_name' => 'Nowy', 'email' => 'blad-maila@example.test', 'role' => 'client_user', 'send_email' => '1',
    ])->assertSessionHas('success')->assertSessionHas('error')->assertSessionHas('new_client_credentials');
    expect(User::where('email', 'blad-maila@example.test')->exists())->toBeTrue();
    expect(session('error'))->not->toContain('provider secret body');
    Log::shouldHaveReceived('warning')->once()->with('client_account_created.mail_failed', Mockery::on(fn ($data) => array_keys($data) === ['user_id', 'error_type']));
});

test('company card does not log credentials or send mail for invalid or forbidden requests', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $company = Company::create(['name' => 'Firma dostępu', 'status' => 'active']);
    $data = ['first_name' => 'Jan', 'last_name' => 'Nowy', 'email' => 'kontrola@example.test', 'role' => 'client_user', 'send_email' => '1'];
    $this->actingAs($admin)->post(route('companies.users.store', $company), $data + ['password' => 'short'])->assertSessionHasErrors('password');
    $client = User::factory()->create()->assignRole('client_admin');
    $this->actingAs($client)->post(route('companies.users.store', $company), $data)->assertForbidden();
    config(['mail.default' => 'log']);
    $this->actingAs($admin)->post(route('companies.users.store', $company), $data)->assertSessionHas('error')->assertSessionHas('new_client_credentials');
    Mail::assertNothingSent();
});

test('client administrator sees temporary password when email is not sent', function () {
    $clientAdmin = User::factory()->create();
    $clientAdmin->assignRole('client_admin');
    $company = Company::create(['name' => 'Firma klienta', 'status' => 'active']);
    $company->users()->attach($clientAdmin, ['is_admin' => true]);

    $this->actingAs($clientAdmin)->post(route('client.users.store'), [
        'first_name' => 'Piotr', 'last_name' => 'Nowy', 'email' => 'piotr-client@example.test',
        'is_admin' => '0',
    ])->assertSessionHas('success')->assertSessionHas('temporary_password');

    Mail::assertNotSent(NewClientUser::class);

    $this->actingAs($clientAdmin)->post(route('client.users.store'), [
        'first_name' => 'Maria', 'last_name' => 'Nowa', 'email' => 'maria-client@example.test',
        'is_admin' => '0', 'send_email' => '1',
    ])->assertSessionHas('success')->assertSessionMissing('temporary_password');

    Mail::assertSent(NewClientUser::class, fn (NewClientUser $mail) => $mail->hasTo('maria-client@example.test'));
});

test('client administrator cannot attach an existing account or change its role', function () {
    $clientAdmin = User::factory()->create();
    $clientAdmin->assignRole('client_admin');
    $company = Company::create(['name' => 'Firma klienta', 'status' => 'active']);
    $company->users()->attach($clientAdmin, ['is_admin' => true]);

    $superadmin = User::factory()->create(['email' => 'owner@example.test']);
    $superadmin->assignRole('superadmin');

    $this->actingAs($clientAdmin)->from(route('client.users'))->post(route('client.users.store'), [
        'first_name' => 'Próba',
        'last_name' => 'Przejęcia',
        'email' => $superadmin->email,
        'is_admin' => '1',
    ])->assertRedirect(route('client.users'))->assertSessionHasErrors('email');

    expect($superadmin->refresh()->hasRole('superadmin'))->toBeTrue()
        ->and($superadmin->hasAnyRole(['client_admin', 'client_user']))->toBeFalse()
        ->and($company->users()->whereKey($superadmin->id)->exists())->toBeFalse();
});

test('crm task assignment mail remains automatic', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $assignedUser = User::factory()->create();
    $assignedUser->assignRole('admin');

    $this->actingAs($admin)->post(route('crm.tasks.store'), [
        'title' => 'Skontaktować się z klientem',
        'assigned_to' => $assignedUser->id,
        'status' => 'todo',
        'priority' => 'medium',
        'due_date' => now()->addDay()->format('Y-m-d'),
    ])->assertSessionHas('success');

    Mail::assertSent(TaskAssigned::class, fn (TaskAssigned $mail) => $mail->hasTo($assignedUser->email));
});
