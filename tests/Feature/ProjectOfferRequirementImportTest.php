<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\Project;
use App\Models\ProjectRequirement;
use App\Models\User;
use App\Services\OfferRequirementImportService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Klient projektu', 'company_type' => 'client']);
    $this->project = Project::create(['number' => 'IMPORT/1', 'name' => 'Projekt testowy', 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'active']);
    $this->offer = Offer::create(['offer_number' => 'OF/1', 'offer_title' => 'Montaż i dostawa', 'company_id' => $this->company->id, 'status' => 'wygrana', 'price_sections' => [
        ['name' => 'Automatyka', 'rows' => [
            ['opis' => 'Czujnik FT-109', 'ilosc' => 2, 'jedn' => 'szt.', 'cena_jedn' => 123.45, 'z_narzutem' => 999999],
            ['opis' => 'Programowanie', 'ilosc' => 4, 'jedn' => 'godz.', 'cena_jedn' => 150, 'z_narzutem' => 999999],
        ]],
    ]]);
    $this->actingAs($this->admin);
});

function offerImportPayload(Offer $offer): array
{
    $preview = app(OfferRequirementImportService::class)->extract($offer);

    return ['offer_id' => $offer->id, 'version' => $preview['version'], 'row_keys' => array_keys($preview['rows']),
        'types' => array_map(fn ($row) => $row['type'], $preview['rows'])];
}

test('project offers preview and import preserves base prices groups and quantities without creating supplier or paid costs', function () {
    $this->get(route('projects.show', [$this->project, 'tab' => 'requirements']))->assertOk()->assertSee('Pobierz dane z oferty');
    $url = route('projects.requirements.from-offer', [$this->project, 'offer_id' => $this->offer->id]);
    $response = $this->get($url)->assertOk()->assertSee('Czujnik FT-109')->assertSee('Cena netto bez narzutu');
    if ($path = getenv('OFFER_IMPORT_QA')) {
        file_put_contents($path, $response->getContent());
    }
    $this->post(route('projects.requirements.from-offer.store', $this->project), offerImportPayload($this->offer) + ['estimated_cost' => 1, 'supplier_company_id' => $this->company->id])->assertSessionHasNoErrors()->assertRedirect();
    $rows = $this->project->requirements()->orderBy('id')->get();
    expect($rows)->toHaveCount(2)->and($rows[0]->type)->toBe('material')->and($rows[0]->group_name)->toBe('Automatyka')
        ->and($rows[0]->quantity)->toBe('2.00')->and($rows[0]->estimated_cost)->toBe('246.90')->and($rows[1]->type)->toBe('service')
        ->and($rows[1]->estimated_cost)->toBe('600.00')->and($rows[0]->supplier_company_id)->toBeNull()
        ->and($rows[0]->status)->toBe('planned')->and($this->project->financialEntries()->count())->toBe(0);
    $this->post(route('projects.requirements.from-offer.store', $this->project), offerImportPayload($this->offer))->assertSessionHasNoErrors();
    expect($this->project->requirements()->count())->toBe(2)->and($this->offer->fresh()->price_sections[0]['rows'][0]['z_narzutem'])->toBe(999999);
});

test('selected rows and types are respected and stale or forged previews cannot import', function () {
    $data = offerImportPayload($this->offer);
    $key = $data['row_keys'][0];
    $data['row_keys'] = [$key];
    $data['types'][$key] = 'service';
    $this->post(route('projects.requirements.from-offer.store', $this->project), $data)->assertSessionHasNoErrors();
    expect($this->project->requirements()->sole()->type)->toBe('service');
    $data['row_keys'] = [str_repeat('a', 64)];
    $this->post(route('projects.requirements.from-offer.store', $this->project), $data)->assertSessionHasErrors('row_keys');
    $data = offerImportPayload($this->offer);
    $sections = $this->offer->price_sections;
    $sections[0]['rows'][0]['cena_jedn'] = 888;
    $this->offer->update(['price_sections' => $sections]);
    $this->post(route('projects.requirements.from-offer.store', $this->project), $data)->assertConflict();
    expect($this->project->requirements()->count())->toBe(1);
});

test('offers becoming projects always require a copy choice and yes opens selected offer preview', function () {
    $html = $this->get(route('projects.index', ['from_offer' => $this->offer->id]))->assertOk()->assertSee('Czy przepisać pozycje oferty')->getContent();
    expect($html)->toContain('name="copy_offer_requirements"', 'name="from_offer"');
    if ($path = getenv('OFFER_IMPORT_QA')) {
        file_put_contents(dirname($path).'/offer-project-question.html', $html);
    }
    $new = ['number' => 'NEW/1', 'name' => 'Nowy', 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'planned', 'contract_value' => 1000, 'from_offer' => $this->offer->id];
    $this->post(route('projects.store'), $new)->assertSessionHasErrors('copy_offer_requirements');
    expect(Project::count())->toBe(1);
    $response = $this->post(route('projects.store'), $new + ['copy_offer_requirements' => 'yes'])->assertSessionHasNoErrors();
    $created = Project::where('number', 'NEW/1')->firstOrFail();
    $response->assertRedirect(route('projects.requirements.from-offer', [$created, 'offer_id' => $this->offer->id]));
    expect($created->requirements()->count())->toBe(0);
    $this->post(route('projects.store'), array_replace($new, ['number' => 'NEW/2', 'copy_offer_requirements' => 'no']))->assertSessionHasNoErrors();
    expect(Project::where('number', 'NEW/2')->firstOrFail()->requirements()->count())->toBe(0);
});

test('offer import respects project membership offer ownership price permissions and disabled modules', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('import-staff'));
    foreach (['projects.view', 'projects.edit', 'projects.requirements.manage', 'projects.requirements.material_prices.view', 'projects.requirements.service_prices.view', 'offers.view', 'offers.prices.view'] as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name));
    }
    $this->project->members()->attach($user);
    $this->offer->update(['assigned_user_id' => $user->id]);
    $this->actingAs($user);
    $url = route('projects.requirements.from-offer', [$this->project, 'offer_id' => $this->offer->id]);
    $this->get($url)->assertOk();
    $other = Offer::create(['offer_number' => 'SECRET', 'offer_title' => 'Poufna oferta', 'company_id' => $this->company->id, 'assigned_user_id' => $this->admin->id]);
    $this->get(route('projects.requirements.from-offer', $this->project))->assertOk()->assertDontSee('Poufna oferta');
    $this->post(route('projects.requirements.from-offer.store', $this->project), array_replace(offerImportPayload($this->offer), ['offer_id' => $other->id]))->assertNotFound();
    $user->revokePermissionTo('offers.prices.view');
    $this->get($url)->assertNotFound();
    $user->givePermissionTo('offers.prices.view');
    $user->revokePermissionTo('projects.requirements.service_prices.view');
    $this->get($url)->assertForbidden();
    $user->givePermissionTo('projects.requirements.service_prices.view');
    $this->project->members()->detach($user);
    $this->get($url)->assertForbidden();
    $this->actingAs($this->admin);
    CompanySettings::create(['name' => 'Firma', 'enabled_modules' => ['projects']]);
    $this->get($url)->assertForbidden();
    expect(ProjectRequirement::count())->toBe(0);
});

test('identical legitimate quote rows remain separate and malformed rows cannot break import', function () {
    $sections = $this->offer->price_sections;
    $sections[0]['rows'][] = $sections[0]['rows'][0];
    $sections[0]['rows'][] = ['opis' => ['bad'], 'ilosc' => 1];
    $sections[0]['rows'][] = ['opis' => 'Błędna ilość', 'ilosc' => -2, 'cena_jedn' => 10];
    $longDescription = str_repeat('Długi opis wykonanych prac instalacyjnych. ', 15);
    $sections[0]['rows'][] = ['opis' => $longDescription, 'ilosc' => 1, 'jedn' => 'usł.', 'cena_jedn' => 1000];
    $this->offer->update(['price_sections' => $sections]);
    $preview = app(OfferRequirementImportService::class)->extract($this->offer);
    expect($preview['rows'])->toHaveCount(4)->and($preview['invalid'])->toBe(2);
    $this->post(route('projects.requirements.from-offer.store', $this->project), offerImportPayload($this->offer))->assertSessionHasNoErrors();
    expect($this->project->requirements()->count())->toBe(4);
    $last = $this->project->requirements()->latest('id')->first();
    expect(mb_strlen($last->name))->toBeLessThanOrEqual(255)->and($last->description)->toContain(trim($longDescription));
});
