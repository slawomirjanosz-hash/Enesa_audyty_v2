<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Services\CompanyAddressCompletion;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['services.gus.key' => null]);
    Http::preventStrayRequests();
});

test('owner synchronization includes the postal code from company settings', function () {
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    CompanySettings::create(['name' => 'Własna firma', 'nip' => '6272394418', 'address' => '16 LIPCA 14', 'city' => 'CHORZÓW', 'postcode' => '41-506']);
    $owner = Company::create(['name' => 'Własna firma', 'is_owner' => true, 'nip' => '6272394418']);

    $this->actingAs($user)->post(route('settings.company.sync-owner'))
        ->assertRedirect(route('settings.company'))->assertSessionHasNoErrors();

    expect($owner->fresh()->postcode)->toBe('41-506');
});

test('completion uses matching owner settings without a registry request', function () {
    CompanySettings::create(['name' => 'Własna firma', 'nip' => '6272394418', 'address' => '16 LIPCA 14', 'city' => 'CHORZÓW', 'postcode' => '41-506']);
    $owner = Company::create(['name' => 'Własna firma', 'is_owner' => true, 'nip' => '6272394418', 'address' => 'ul. 16 Lipca 14', 'city' => 'Chorzów']);
    $service = app(CompanyAddressCompletion::class);
    $plan = $service->plan($owner);

    expect($plan['status'])->toBe('ready')->and($plan['source'])->toBe('company_settings');
    expect($service->apply($owner, $plan['changes']))->toBeTrue();
    expect($owner->fresh()->postcode)->toBe('41-506')->and($owner->fresh()->address)->toBe('ul. 16 Lipca 14');
    Http::assertNothingSent();
});

test('command previews and explicitly applies only matching missing client and supplier postal codes', function () {
    Http::fake(['*' => Http::response(['result' => ['subject' => ['nip' => '1234567890', 'name' => 'Rejestrowa nazwa', 'residenceAddress' => 'Testowa 12, 00-123 Warszawa']]])]);
    $client = Company::create(['name' => 'Klient', 'company_type' => 'client', 'nip' => '1234567890', 'address' => 'ul. Testowa 12', 'city' => 'Warszawa', 'email' => 'biuro@example.com']);
    $supplier = Company::create(['name' => 'Dostawca', 'company_type' => 'supplier', 'nip' => '1234567890', 'address' => 'Testowa 12', 'city' => 'Warszawa']);
    $complete = Company::create(['name' => 'Pełny', 'company_type' => 'client', 'postcode' => '99-999']);
    $archived = Company::create(['name' => 'Archiwum', 'company_type' => 'client', 'archived_at' => now()]);

    $this->artisan('companies:complete-addresses')->assertSuccessful();
    expect($client->fresh()->postcode)->toBeNull()->and($supplier->fresh()->postcode)->toBeNull();
    $this->artisan('companies:complete-addresses', ['--apply' => true])->assertSuccessful();
    expect($client->fresh()->postcode)->toBe('00-123')->and($supplier->fresh()->postcode)->toBe('00-123');
    expect($client->fresh()->name)->toBe('Klient')->and($client->fresh()->email)->toBe('biuro@example.com');
    expect($complete->fresh()->postcode)->toBe('99-999')->and($archived->fresh()->postcode)->toBeNull();
});

test('completion rejects conflicting buildings localities missing codes and unavailable registries', function ($address, $city, $raw, $httpStatus, $expected) {
    Http::fake(['*' => Http::response(['result' => ['subject' => ['name' => 'Firma', 'residenceAddress' => $raw]]], $httpStatus)]);
    $company = Company::create(['name' => 'Klient', 'nip' => '1234567890', 'address' => $address, 'city' => $city]);
    $plan = app(CompanyAddressCompletion::class)->plan($company);
    expect($plan['status'])->toBe($expected)->and($plan['changes'])->toBe([]);
    expect($company->fresh()->postcode)->toBeNull();
})->with([
    ['Testowa 1/2', 'Warszawa', 'Testowa 12, 00-123 Warszawa', 200, 'address_mismatch'],
    ['Testowa 12', 'Kraków', 'Testowa 12, 00-123 Warszawa', 200, 'address_mismatch'],
    ['Testowa 12', 'Warszawa', 'Testowa 12, Warszawa', 200, 'source_without_postcode'],
    ['Testowa 12', 'Warszawa', '', 429, 'registry_unavailable'],
]);

test('completion does not overwrite address edits or postal codes saved after preview', function (bool $changePostcode) {
    Http::fake(['*' => Http::response(['result' => ['subject' => ['name' => 'Firma', 'residenceAddress' => 'Testowa 12, 00-123 Warszawa']]])]);
    $company = Company::create(['name' => 'Klient', 'nip' => '1234567890', 'address' => 'Testowa 12', 'city' => 'Warszawa']);
    $service = app(CompanyAddressCompletion::class);
    $plan = $service->plan($company);
    Company::findOrFail($company->id)->update($changePostcode ? ['postcode' => '99-999'] : ['address' => 'Nowa 5']);

    expect($service->apply($company, $plan['changes']))->toBeFalse();
    expect($company->fresh()->postcode)->toBe($changePostcode ? '99-999' : null);
})->with([true, false]);
