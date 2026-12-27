<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Services\CourtCatalog;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function proceedingWorker(string $role = 'lawyer'): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(Role::findOrCreate($role));
    $user->givePermissionTo(Permission::findOrCreate('orders.view'));

    return $user;
}

beforeEach(function () {
    config(['orders.profile' => 'general', 'orders.real_mail' => false]);
    CompanySettings::create(['name' => 'Test podpowiedzi', 'enabled_modules' => ['orders', 'dashboard']]);
    Queue::fake();
});

test('court and proceeding suggestions are authenticated scoped to the module and contain no case data', function () {
    $url = route('orders.proceeding-options', ['kind' => 'court', 'q' => 'Warszawa']);
    $this->get($url)->assertRedirect(route('login'));
    $user = proceedingWorker();
    $this->actingAs($user)->getJson($url)->assertOk()->assertJsonStructure(['suggestions' => [['value', 'detail']], 'total'])->assertDontSee('Gliwicach');
    $regional = $this->getJson(route('orders.proceeding-options', ['kind' => 'court', 'q' => 'okręgowy']))->assertOk();
    expect($regional->json('suggestions.0.value'))->toBe('Sąd Okręgowy w Gliwicach');
    $this->getJson(route('orders.proceeding-options', ['kind' => 'type', 'q' => 'sanacja']))->assertOk()->assertJsonPath('suggestions.0.value', 'Postępowanie sanacyjne');
    $this->getJson(route('orders.proceeding-options', ['kind' => 'password']))->assertUnprocessable();
    $this->getJson(route('orders.proceeding-options', ['kind' => 'court', 'q' => str_repeat('a', 121)]))->assertUnprocessable();
    $this->actingAs(proceedingWorker('client_user'))->getJson($url)->assertForbidden();
    $this->actingAs($user);
    CompanySettings::first()->update(['enabled_modules' => ['dashboard']]);
    $this->getJson($url)->assertForbidden();
});

test('proceeding form offers both accessible pickers and still saves chosen or manually entered names', function () {
    $owner = proceedingWorker();
    $client = Company::create(['name' => 'Klient podpowiedzi', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Sprawa podpowiedzi', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $page = $this->actingAs($owner)->get(route('orders.show', [$order, 'tab' => 'proceedings']))->assertOk()->assertSee('proceeding-picker.js')->assertSee('np. Gliwice, Warszawa, okręgowy');
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$page->getContent());
    $xp = new DOMXPath($dom);
    expect($xp->query('//*[@data-proceeding-picker]')->length)->toBe(2)->and($xp->query('//input[@name="court" and @role="combobox" and @aria-controls]')->length)->toBe(1)->and($xp->query('//input[@name="type" and @role="combobox"]')->length)->toBe(1);
    if ($preview = getenv('COURT_PICKER_QA')) {
        file_put_contents($preview.'/case.html', $page->getContent());
        $fixtures = [];
        foreach (['court' => ['', 'Warszawa', 'okręgowy', 'Gliwice'], 'type' => ['', 'sanacja']] as $kind => $queries) {
            foreach ($queries as $query) {
                $fixtures[$kind.'|'.$query] = app(CourtCatalog::class)->search($kind, $query);
            }
        }
        file_put_contents($preview.'/responses.json', json_encode($fixtures, JSON_UNESCAPED_UNICODE));
    }
    foreach ([['Sąd Okręgowy w Gliwicach', 'Postępowanie upadłościowe'], ['Własna nazwa sądu — wydział testowy', 'Własny rodzaj postępowania']] as $i => $values) {
        $this->post(route('orders.proceedings', $order), ['court' => $values[0], 'type' => $values[1], 'signature' => 'TEST/'.$i])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('legal_order_proceedings', ['legal_order_id' => $order->id, 'court' => $values[0], 'type' => $values[1]]);
    }
    $this->actingAs(proceedingWorker())->post(route('orders.proceedings', $order), ['court' => 'Sąd Rejonowy w Gliwicach', 'signature' => 'PRIVATE'])->assertNotFound();
});
