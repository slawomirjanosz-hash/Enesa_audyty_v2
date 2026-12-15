<?php

use App\Models\AuditorCompanyAccess;
use App\Models\Company;
use App\Models\User;
use Spatie\Permission\Models\Role;

test('sidebar logo opens the owner company only for users who can view it', function (bool $hasAccess) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('auditor'));
    Company::create(['name' => 'Inny klient']);
    $owner = Company::create(['name' => 'Moja firma', 'is_owner' => true]);
    if ($hasAccess) {
        AuditorCompanyAccess::create(['auditor_id' => $user->id, 'company_id' => $owner->id, 'can_view_documents' => true]);
    }

    $html = $this->actingAs($user)->get(route('documents.index'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $logo = (new DOMXPath($dom))->query('//div[@class="sidebar-logo"]/a')->item(0);
    expect($logo->getAttribute('href'))->toBe($hasAccess ? route('companies.show', $owner) : route('home'));
    $this->get(route('companies.show', $owner))->assertStatus($hasAccess ? 200 : 403);
})->with([true, false]);

test('sidebar logo keeps the home destination when there is no active owner company', function (bool $archived) {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin'));
    Company::create(['name' => 'Zwykły klient']);
    if ($archived) {
        Company::create(['name' => 'Dawna firma', 'is_owner' => true, 'archived_at' => now()]);
    }

    $html = $this->actingAs($user)->get(route('documents.index'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $logo = (new DOMXPath($dom))->query('//div[@class="sidebar-logo"]/a')->item(0);
    expect($logo->getAttribute('href'))->toBe(route('home'));
})->with([true, false]);
