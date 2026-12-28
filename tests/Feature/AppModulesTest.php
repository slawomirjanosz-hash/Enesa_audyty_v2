<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Offer;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['superadmin', 'admin'] as $role) {
        Role::findOrCreate($role);
    }
});

test('independent sidebar modules remain visible outside the audit group', function (bool $auditsEnabled) {
    CompanySettings::create([
        'name' => 'PRINŻ test',
        'enabled_modules' => array_merge(['dashboard', 'expenses', 'warehouse', 'cylinders'], $auditsEnabled ? ['audits'] : []),
    ]);
    $user = User::factory()->create();
    $user->assignRole('superadmin');
    $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);
    foreach (['expenses.index', 'warehouse.index'] as $route) {
        expect($xpath->query('//aside[@id="sidebar"]/nav/ul/li/a[@href="'.route($route).'"]')->length)->toBe(1);
        $this->get(route($route))->assertOk();
    }
    expect($xpath->query('//aside[@id="sidebar"]/nav/ul/li/ul[@id="cylinders-navigation"]')->length)->toBe(1);
    $this->get(route('cylinders.index'))->assertOk();
})->with([false, true]);

test('invoice menu respects its own permissions independently of audit access', function () {
    CompanySettings::create(['name' => 'PRINŻ test', 'enabled_modules' => ['dashboard', 'expenses', 'audits']]);
    $role = Role::findOrCreate('invoice_menu_test');
    $role->givePermissionTo(Permission::findOrCreate('dashboard.view'));
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('Rozliczenia faktur');
    $this->get(route('expenses.index'))->assertForbidden();
    $user->givePermissionTo(Permission::findOrCreate('expenses.use'));
    $this->get(route('dashboard'))->assertOk()->assertSee('Rozliczenia faktur')->assertDontSee('System Audytów');
    $this->get(route('expenses.index'))->assertOk();
    CompanySettings::firstOrFail()->update(['enabled_modules' => ['dashboard', 'audits']]);
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Rozliczenia faktur');
    $this->get(route('expenses.index'))->assertForbidden();
});

test('superadmin configures modules for the whole application in company settings', function () {
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');

    $this->actingAs($superadmin)
        ->post(route('settings.company.update'), [
            'name' => 'Firma instalatorska',
            'primary_color' => '#1A4D3A',
            'welcome_page_mode' => 'general',
            'enabled_modules' => ['dashboard', 'crm', 'offers'],
        ])
        ->assertRedirect(route('settings.company'));

    expect(CompanySettings::first()->enabled_modules)->toBe(['dashboard', 'crm', 'offers'])
        ->and(CompanySettings::first()->short_name)->toBe('FI');
});

test('disabled application modules disappear from navigation and reject direct access', function () {
    CompanySettings::create([
        'name' => 'Firma instalatorska',
        'primary_color' => '#1A4D3A',
        'welcome_page_mode' => 'general',
        'enabled_modules' => ['dashboard', 'crm', 'offers'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Widok kart klientów')
        ->assertDontSee('Widok audytora')
        ->assertSee('CRM')
        ->assertSee('Strefa Ofert')
        ->assertDontSee('System Audytów')
        ->assertDontSee('Strefa klienta');

    $this->actingAs($admin)->get(route('audit-types.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('client-zone.index'))->assertForbidden();
});

test('disabled audits module disappears from CRM and audits tab cannot be forced by URL', function () {
    CompanySettings::create([
        'name' => 'Firma instalatorska',
        'enabled_modules' => ['dashboard', 'crm', 'offers'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Company::create([
        'name' => 'Klient CRM',
        'company_type' => 'client',
        'status' => 'active',
    ]);

    $this->actingAs($admin)
        ->get(route('crm.index', ['tab' => 'companies']))
        ->assertOk()
        ->assertDontSee(route('crm.index', ['tab' => 'audits']), false)
        ->assertDontSee('audits-tbody', false);

    $this->actingAs($admin)
        ->get(route('crm.index', ['tab' => 'audits']))
        ->assertOk()
        ->assertSee('Aktywne firmy')
        ->assertSee('Klient CRM')
        ->assertDontSee('audits-tbody', false);
});

test('offer numbers use the editable company short name', function () {
    CompanySettings::create([
        'name' => 'Prinż Cieszyn',
        'short_name' => 'PRINZ',
    ]);

    $firstNumber = Offer::generateNumber();
    Offer::create([
        'offer_number' => $firstNumber,
        'offer_full_number' => $firstNumber,
        'status' => 'w_toku',
    ]);

    expect($firstNumber)->toBe('OF_PRINZ_'.now()->format('Ymd').'_001')
        ->and(Offer::generateNumber())->toBe('OF_PRINZ_'.now()->format('Ymd').'_002');
});

test('company display name can be saved independently of its legal name and offer prefix', function () {
    $settings = CompanySettings::create([
        'name' => 'PRINŻ CIESZYN SP. Z O. O.',
        'short_name' => 'PRI',
        'enabled_modules' => ['dashboard', 'offers'],
    ]);
    $admin = User::factory()->create()->assignRole('superadmin');
    $this->actingAs($admin)->get(route('settings.company'))
        ->assertOk()->assertSee('Wyświetlana nazwa w aplikacji');

    $payload = [
        'name' => $settings->name,
        'short_name' => 'PRI',
        'app_display_name' => 'PRINŻ <Cieszyn>',
        'primary_color' => '#203D60',
        'welcome_page_mode' => 'general',
        'enabled_modules' => ['dashboard', 'offers'],
    ];
    $this->post(route('settings.company.update'), $payload)
        ->assertRedirect(route('settings.company'))->assertSessionHasNoErrors();
    expect($settings->fresh()->name)->toBe($payload['name'])
        ->and($settings->fresh()->app_display_name)->toBe('PRINŻ <Cieszyn>')
        ->and(Offer::generateNumber())->toBe('OF_PRI_'.now()->format('Ymd').'_001');
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('<span class="sidebar-logo-text">PRINŻ &lt;Cieszyn&gt;</span>', false);

    $this->post(route('settings.company.update'), array_replace($payload, ['app_display_name' => '']))
        ->assertRedirect(route('settings.company'))->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertOk()
        ->assertSee('<span class="sidebar-logo-text">PRI</span>', false);
});

test('company website accepts a domain without protocol and rejects invalid or unsafe addresses', function () {
    $settings = CompanySettings::create(['name' => 'Firma testowa', 'enabled_modules' => ['dashboard']]);
    $admin = User::factory()->create()->assignRole('superadmin');
    $this->actingAs($admin)->get(route('settings.company'))->assertOk()
        ->assertDontSee('enesa.pl')->assertDontSee('np. ENESA')->assertDontSee('OF_PRINZ');
    $payload = ['name' => $settings->name, 'primary_color' => '#203D60', 'welcome_page_mode' => 'general'];

    foreach ([
        'introl-energomontaz.pl' => 'https://introl-energomontaz.pl',
        ' introl-energomontaż.pl ' => 'https://introl-energomontaż.pl',
        'www.example.com' => 'https://www.example.com',
        'https://example.com/kontakt?lang=pl#adres' => 'https://example.com/kontakt?lang=pl#adres',
        'http://example.com' => 'http://example.com',
    ] as $input => $expected) {
        $this->post(route('settings.company.update'), $payload + ['website' => $input])
            ->assertRedirect(route('settings.company'))->assertSessionHasNoErrors();
        expect($settings->fresh()->website)->toBe($expected);
    }

    foreach (['javascript:alert(1)', 'data:text/html,test', 'ftp://example.com', 'to nie jest adres', ['example.com']] as $input) {
        $this->post(route('settings.company.update'), $payload + ['website' => $input])
            ->assertSessionHasErrors('website');
        expect($settings->fresh()->website)->toBe('http://example.com');
    }
    $this->post(route('settings.company.update'), $payload + ['website' => ''])
        ->assertRedirect(route('settings.company'))->assertSessionHasNoErrors();
    expect($settings->fresh()->website)->toBeNull();
});

test('offer sequence continues across months branding changes deleted offers and manual numbers', function () {
    $this->travelTo(Carbon::parse('2026-10-06'));
    CompanySettings::create(['name' => 'Nowa firma', 'short_name' => 'NOWA']);
    foreach (['OF_STARA_20260930_009', 'WŁASNA_014', 'OF_STARA_20260801_003', 'OF_STARA_20260930_999abc', 'bez_numeru'] as $number) {
        $offer = Offer::create(['offer_number' => $number, 'offer_full_number' => $number, 'status' => 'w_toku']);
        if ($number === 'WŁASNA_014') {
            $offer->delete();
        }
    }
    Offer::create(['offer_number' => 'SZ_STARA_20260901_099', 'offer_full_number' => 'SZ_STARA_20260901_099', 'is_template' => true, 'status' => 'w_toku']);
    expect(Offer::generateNumber())->toBe('OF_NOWA_20261006_015')
        ->and(Offer::generateNumber(true))->toBe('SZ_NOWA_20261006_100');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $html = $this->actingAs($admin)->get(route('offers.create'))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML($html);
    $input = (new DOMXPath($dom))->query('//input[@name="offer_number"]')->item(0);
    expect($input->getAttribute('value'))->toBe('OF_NOWA_20261006_015')
        ->and($input->hasAttribute('readonly'))->toBeFalse()
        ->and($input->hasAttribute('disabled'))->toBeFalse();
});

test('staff login redirects to the first enabled module', function () {
    CompanySettings::create([
        'name' => 'Firma bez dashboardu',
        'primary_color' => '#1A4D3A',
        'welcome_page_mode' => 'general',
        'enabled_modules' => ['crm', 'offers'],
    ]);
    $admin = User::factory()->create(['password' => 'password']);
    $admin->assignRole('admin');

    $this->post('/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('crm.index'));
});

test('dashboard shows company creation date in table and last change on card', function () {
    CompanySettings::create([
        'name' => 'Firma testowa',
        'enabled_modules' => ['dashboard', 'crm'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $company = Company::create([
        'name' => 'Klient datowany',
        'company_type' => 'client',
        'status' => 'active',
        'show_in_dashboard' => true,
    ]);
    $company->forceFill([
        'created_at' => '2026-07-01 08:15:00',
        'updated_at' => '2026-08-12 16:40:00',
    ])->saveQuietly();

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Data dodania')
        ->assertSee('01.07.2026 08:15')
        ->assertSee('Ostatnia zmiana: 12.08.2026 16:40')
        ->assertSee('aria-label="Otwórz kartę klienta Klient datowany"', false)
        ->assertSee('.client-tile .tile-btn-primary::after', false)
        ->assertSee(route('companies.show', $company), false)
        ->assertSee('data-sort-value="2026-07-01 08:15:00"', false);
});

test('dashboard shows only current user open task count', function () {
    CompanySettings::create([
        'name' => 'Firma zadaniowa',
        'enabled_modules' => ['dashboard', 'crm'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $otherUser = User::factory()->create();
    $otherUser->assignRole('admin');

    Task::create(['title' => 'Moje zadanie pierwsze', 'assigned_to' => $admin->id, 'created_by' => $admin->id, 'status' => 'todo', 'priority' => 'medium']);
    Task::create(['title' => 'Moje zadanie drugie', 'assigned_to' => $admin->id, 'created_by' => $admin->id, 'status' => 'in_progress', 'priority' => 'high']);
    Task::create(['title' => 'Moje zakończone', 'assigned_to' => $admin->id, 'created_by' => $admin->id, 'status' => 'done', 'priority' => 'low']);
    Task::create(['title' => 'Zadanie innej osoby', 'assigned_to' => $otherUser->id, 'created_by' => $admin->id, 'status' => 'todo', 'priority' => 'medium']);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-dashboard-stat="my-open-tasks"', false)
        ->assertSeeInOrder(['>2</div>', 'Moje zadania do zrobienia'], false);
});

test('dashboard highlights overdue and newly assigned tasks', function () {
    CompanySettings::create([
        'name' => 'Firma alertów',
        'enabled_modules' => ['dashboard', 'crm'],
    ]);
    $employee = User::factory()->create(['dashboard_tasks_seen_id' => 0]);
    $employee->assignRole('admin');
    $manager = User::factory()->create();
    $manager->assignRole('admin');

    Task::create([
        'title' => 'Nowe zadanie po terminie',
        'assigned_to' => $employee->id,
        'created_by' => $manager->id,
        'status' => 'todo',
        'priority' => 'high',
        'due_date' => now()->subHour(),
    ]);

    $this->actingAs($employee->refresh())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-task-alert="red"', false)
        ->assertSee('data-task-alert="green"', false)
        ->assertSee('Nowe zadania: 1');

    $this->actingAs($employee->refresh())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-task-alert="red"', false)
        ->assertDontSee('data-task-alert="green"', false)
        ->assertDontSee('Nowe zadania: 1');
});

test('dashboard shows another users overdue tasks without flashing red', function () {
    CompanySettings::create([
        'name' => 'Firma cudzych zadań',
        'enabled_modules' => ['dashboard', 'crm'],
    ]);
    $viewer = User::factory()->create();
    $viewer->assignRole('admin');
    $assignee = User::factory()->create();
    $assignee->assignRole('admin');

    Task::create([
        'title' => 'Zaległe zadanie innego użytkownika',
        'assigned_to' => $assignee->id,
        'created_by' => $viewer->id,
        'status' => 'todo',
        'priority' => 'medium',
        'due_date' => now()->subDay(),
    ]);

    $this->actingAs($viewer)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['>1</div>', 'Zadania po terminie'], false)
        ->assertSee('Zaległe zadania innych użytkowników')
        ->assertDontSee('data-task-alert="red"', false);
});

test('dashboard does not reveal other users overdue tasks without team calendar access', function () {
    CompanySettings::create([
        'name' => 'Firma prywatnych zadań',
        'enabled_modules' => ['dashboard', 'crm', 'calendar'],
    ]);
    $viewer = User::factory()->create();
    $role = Role::findOrCreate('pracownik_bez_zadan_zespolu');
    $role->givePermissionTo([
        Permission::findOrCreate('dashboard.view'),
        Permission::findOrCreate('crm.view'),
    ]);
    $viewer->assignRole($role);
    $assignee = User::factory()->create();
    $assignee->assignRole('admin');

    Task::create([
        'title' => 'Ukryte zaległe zadanie innej osoby',
        'assigned_to' => $assignee->id,
        'created_by' => $assignee->id,
        'status' => 'todo',
        'priority' => 'medium',
        'due_date' => now()->subDay(),
    ]);

    $this->actingAs($viewer)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['>0</div>', 'Zadania po terminie'], false)
        ->assertSee('Wszystko na czas')
        ->assertDontSee('Zaległe zadania innych użytkowników')
        ->assertDontSee('data-task-alert="red"', false);
});

test('dashboard document visibility is controlled separately from document module access', function () {
    CompanySettings::create(['name' => 'Firma dokumentów', 'enabled_modules' => ['dashboard', 'crm', 'documents']]);
    $company = Company::create(['name' => 'Klient z dokumentem', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true]);
    Document::create([
        'company_id' => $company->id, 'type' => 'upload', 'original_filename' => 'instrukcja.pdf',
        'stored_path' => 'documents/instrukcja.pdf', 'mime_type' => 'application/pdf', 'size' => 100,
    ]);
    $user = User::factory()->create();
    $role = Role::findOrCreate('pracownik_dashboard_dokumenty');
    $role->givePermissionTo([
        Permission::findOrCreate('dashboard.view'), Permission::findOrCreate('crm.view'), Permission::findOrCreate('documents.view'),
    ]);
    $user->assignRole($role);

    $this->actingAs($user)->get(route('documents.index'))->assertOk()->assertSee('instrukcja.pdf');
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee('data-dashboard-metric="documents"', false);

    $role->givePermissionTo(Permission::findOrCreate('dashboard.documents.view'));
    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('data-dashboard-metric="documents"', false)->assertSee('1 dokument');
});

test('dashboard CRM counters exclude project tasks and archived registrations', function () {
    CompanySettings::create(['name' => 'Firma liczników', 'enabled_modules' => ['dashboard', 'crm', 'projects']]);
    $admin = User::factory()->create(['dashboard_tasks_seen_id' => 0]);
    $admin->assignRole('admin');
    $client = Company::create([
        'name' => 'Klient projektu', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true,
    ]);
    Company::create([
        'name' => 'Stara rejestracja', 'company_type' => 'client', 'status' => 'pending', 'archived_at' => now(),
    ]);
    $project = Project::create([
        'number' => 'PRJ/DASH/001', 'name' => 'Projekt z zaległością', 'company_id' => $client->id,
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 0, 'created_by' => $admin->id,
    ]);
    $project->tasks()->create([
        'title' => 'Zaległe zadanie projektu', 'assigned_to' => $admin->id, 'created_by' => $admin->id,
        'status' => 'todo', 'priority' => 'high', 'due_date' => now()->subDay(),
    ]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['>0</div>', 'Nowe rejestracje'], false)
        ->assertSeeInOrder(['>0</div>', 'Zadania po terminie'], false)
        ->assertSeeInOrder(['>0</div>', 'Moje zadania do zrobienia'], false)
        ->assertSee('title="Zadania projektowe po terminie">! 1', false);
});

test('admin saves the priority order of dashboard clients', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $first = Company::create(['name' => 'Pierwszy klient', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true]);
    $second = Company::create(['name' => 'Drugi klient', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true]);

    $this->actingAs($admin)->patchJson(route('dashboard.companies.order'), [
        'company_ids' => [$second->id, $first->id],
    ])->assertOk()->assertJson(['saved' => true]);

    expect($second->refresh()->dashboard_position)->toBe(1)
        ->and($first->refresh()->dashboard_position)->toBe(2);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Drugi klient', 'Pierwszy klient'])
        ->assertSee('Priorytet');
});

test('dashboard client priority is unavailable to readers and rejects incomplete orders', function () {
    $first = Company::create(['name' => 'Pierwszy klient', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true, 'dashboard_position' => 1]);
    $second = Company::create(['name' => 'Drugi klient', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true, 'dashboard_position' => 2]);
    $reader = User::factory()->create(['individual_permissions' => true]);
    $reader->assignRole(Role::findOrCreate('supervisory_board'));
    $reader->givePermissionTo(Permission::findOrCreate('system.full_read_only'));

    $this->actingAs($reader)->get(route('dashboard'))->assertOk()
        ->assertDontSee('aria-label="Zmień kolejność:', false);
    $this->patchJson(route('dashboard.companies.order'), ['company_ids' => [$second->id, $first->id]])->assertForbidden();

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('aria-label="Zmień kolejność: Pierwszy klient"', false);
    $this->patchJson(route('dashboard.companies.order'), ['company_ids' => [$second->id]])->assertStatus(422);
    expect($first->refresh()->dashboard_position)->toBe(1)
        ->and($second->refresh()->dashboard_position)->toBe(2);
});
