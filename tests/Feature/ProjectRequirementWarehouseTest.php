<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Project;
use App\Models\User;
use App\Models\WarehouseDocument;
use App\Models\WarehouseItem;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    CompanySettings::create(['name' => 'Baza materiałów', 'enabled_modules' => array_keys(CompanySettings::APP_MODULES)]);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->project = Project::create(['number' => 'MAT/1', 'name' => 'Projekt magazynowy', 'status' => 'active', 'manager_id' => $this->admin->id]);
    $this->supplier = Company::create(['name' => 'Producent urządzenia', 'company_type' => 'supplier', 'status' => 'active']);
    $this->requirement = $this->project->requirements()->create([
        'type' => 'material', 'name' => str_repeat('Urządzenie ', 22), 'group_name' => str_repeat('Grupa ', 19), 'technology' => 'FT-109', 'description' => str_repeat('Pełny opis urządzenia. ', 260),
        'quantity' => 4, 'unit' => 'szt.', 'estimated_cost' => 493.80, 'supplier_company_id' => $this->supplier->id, 'supplier' => $this->supplier->name,
        'status' => 'purchased', 'needed_by' => '2026-12-15', 'responsible_id' => $this->admin->id, 'created_by' => $this->admin->id,
    ]);
    $this->actingAs($this->admin);
});

test('adding a project position preserves all data with zero stock and repeated submissions create no duplicates or financial changes', function () {
    $url = route('projects.requirements.warehouse', [$this->project, $this->requirement]);
    $entry = $this->project->financialEntries()->create([
        'type' => 'cost', 'name' => 'Rzeczywista faktura', 'amount' => 493.80,
        'status' => 'issued', 'entry_date' => '2026-12-15', 'created_by' => $this->admin->id,
    ]);
    $finance = $entry->refresh()->getAttributes();
    $this->post($url)->assertRedirect(route('projects.show', [$this->project, 'tab' => 'requirements']));
    $item = WarehouseItem::sole();
    expect($item->quantity)->toBe('0.000')->and($item->unit_cost)->toBe('123.45')
        ->and($item->name)->toBe($this->requirement->name)->and($item->category)->toBe($this->requirement->group_name)
        ->and($item->description)->toBe($this->requirement->description)
        ->and($item->project_requirement_data)->toMatchArray(['type' => 'material', 'technology' => 'FT-109', 'quantity' => '4.00', 'estimated_cost' => '493.80', 'needed_by' => '2026-12-15', 'supplier_name' => $this->supplier->name, 'responsible_name' => $this->admin->name, 'project_number' => 'MAT/1']);
    $this->post($url)->assertRedirect();
    expect(WarehouseItem::count())->toBe(1)->and(WarehouseDocument::count())->toBe(0)
        ->and($this->requirement->fresh()->quantity)->toBe('4.00')->and($entry->fresh()->getAttributes())->toBe($finance);
    $response = $this->get(route('projects.show', [$this->project, 'tab' => 'requirements']))->assertOk()->assertSee('disabled title="Już dodano do magazynu"', false);
    $this->get(route('warehouse.items.show', $item))->assertOk()->assertSee('FT-109')->assertSee($this->admin->name);
    if ($dir = getenv('WAREHOUSE_CATALOG_QA')) {
        file_put_contents($dir.'/catalog-project.html', $response->getContent());
        file_put_contents($dir.'/catalog-item.html', $this->get(route('warehouse.items.show', $item))->getContent());
    }
});

test('zero stock materials and services can be reused in another project without issuing stock', function () {
    $service = $this->project->requirements()->create(['type' => 'service', 'name' => 'Montaż urządzenia', 'quantity' => 2, 'unit' => 'roboczogodzina', 'status' => 'planned', 'description' => 'Zakres montażu']);
    $this->post(route('projects.requirements.warehouse', [$this->project, $service]))->assertRedirect();
    $item = WarehouseItem::sole();
    $other = Project::create(['number' => 'MAT/2', 'name' => 'Kolejny projekt', 'status' => 'active']);
    $response = $this->getJson(route('projects.requirements.warehouse-catalog', [$other, 'q' => 'Montaż']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.type', 'service')->assertJsonPath('0.unit', 'roboczogodzina');
    if ($dir = getenv('WAREHOUSE_CATALOG_QA')) {
        file_put_contents($dir.'/catalog.json', $response->getContent());
    }
    $this->post(route('projects.requirements.store', $other), ['warehouse_item_id' => $item->id, 'type' => 'service', 'name' => $item->name, 'quantity' => 3, 'unit' => $item->unit, 'status' => 'planned', 'description' => $item->description])->assertRedirect();
    expect($other->requirements()->sole()->warehouse_item_id)->toBe($item->id)->and($item->fresh()->quantity)->toBe('0.000')->and(WarehouseDocument::count())->toBe(0);
    $item->is_active = false;
    $item->save();
    $this->getJson(route('projects.requirements.warehouse-catalog', $other))->assertJsonCount(0);
    $this->postJson(route('projects.requirements.store', $other), ['warehouse_item_id' => $item->id, 'type' => 'material', 'name' => 'Test', 'quantity' => 1, 'status' => 'planned'])->assertUnprocessable();
});

test('warehouse transfer respects project warehouse module and price permissions', function () {
    $other = Project::create(['number' => 'OTHER', 'name' => 'Inny', 'status' => 'active']);
    $this->post(route('projects.requirements.warehouse', [$other, $this->requirement]))->assertNotFound();
    $staff = User::factory()->create();
    $role = Role::findOrCreate('catalog-staff');
    foreach (['projects.view', 'projects.edit', 'projects.requirements.manage', 'warehouse.view'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission));
    }
    $staff->assignRole($role);
    $this->project->members()->attach($staff);
    $this->actingAs($staff)->post(route('projects.requirements.warehouse', [$this->project, $this->requirement]))->assertForbidden();
    $staff->givePermissionTo('warehouse.manage');
    $this->post(route('projects.requirements.warehouse', [$this->project, $this->requirement]))->assertForbidden();
    $this->getJson(route('projects.requirements.warehouse-catalog', $other))->assertForbidden();
    $this->actingAs($this->admin)->post(route('projects.requirements.warehouse', [$this->project, $this->requirement]))->assertRedirect();
    $this->actingAs($staff)->getJson(route('projects.requirements.warehouse-catalog', $this->project))->assertOk()->assertJsonPath('0.unit_cost', null)->assertJsonMissingPath('0.estimated_cost')->assertJsonMissingPath('0.project_requirement_data');
    CompanySettings::first()->update(['enabled_modules' => ['projects']]);
    $this->actingAs($this->admin)->post(route('projects.requirements.warehouse', [$this->project, $this->requirement]))->assertForbidden();
});
