<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Project;
use App\Models\ProjectProtocol;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('admin'));
    $this->project = Project::create(['number' => 'PR/2026/014', 'name' => 'Modernizacja instalacji technologicznej', 'status' => 'active', 'manager_id' => $this->admin->id]);
    $this->supplier = Company::create(['company_type' => 'supplier', 'name' => 'Przykładowy dostawca Sp. z o.o.', 'status' => 'active', 'nip' => '1234567890', 'address' => 'Przemysłowa 12', 'postcode' => '40-020', 'city' => 'Katowice']);
    CompanySettings::create(['name' => 'Firma testowa', 'primary_color' => '#203D60', 'address' => 'Techniczna 10', 'city' => 'Warszawa', 'postcode' => '00-001', 'nip' => '9876543210']);
    $this->data = ['revision' => 0, 'supplier_company_id' => $this->supplier->id, 'acceptance_date' => '2026-09-21', 'kind' => 'partial', 'outcome' => 'reserved', 'invoice_decision' => 'conditional',
        'place' => 'Zakład produkcyjny, hala nr 2', 'reference' => 'ZAM/2026/128', 'description' => 'Odbiór dostawy armatury oraz montażu instalacji. Sprawdzono zgodność z zamówieniem i dokumentacją techniczną.',
        'remarks' => 'Uzupełnić oznaczenia zaworów oraz dostarczyć brakujący atest.', 'remedy_deadline' => '2026-09-28', 'invoice_conditions' => 'Faktura po potwierdzeniu usunięcia uwag przez odbierającego.',
        'attachments' => "1. Dokumentacja powykonawcza\n2. Wyniki prób szczelności", 'receiver_name' => 'Jan Kowalski', 'supplier_representative' => 'Anna Nowak',
        'items' => [['name' => 'Dostawa i montaż zaworu regulacyjnego DN80', 'quantity' => 2, 'unit' => 'szt.', 'price' => '1234.56', 'vat' => '23']]];
    $this->actingAs($this->admin);
});

test('manual protocol scope removes prices and survives editing copying and PDF rendering', function () {
    $data = array_replace($this->data, ['items_mode' => 'manual', 'manual_items_description' => 'Odbiór zgodnie z umową ZAM/2026/128.']);
    $this->post(route('projects.protocols.store', $this->project), $data)->assertRedirect()->assertSessionHasNoErrors();
    $protocol = ProjectProtocol::firstOrFail();
    expect($protocol->items)->toBe([])->and($protocol->items_mode)->toBe('manual');
    $html = view('projects.protocols.pdf', compact('protocol'))->render();
    expect($html)->toContain($data['manual_items_description'])->not->toContain('Cena netto')->not->toContain('Brutto:')->not->toContain($this->data['items'][0]['name']);
    $this->get(route('projects.protocols.edit', [$this->project, $protocol]))->assertOk()->assertSee($data['manual_items_description']);
    $this->get(route('projects.protocols.copy', [$this->project, $protocol]))->assertOk()->assertSee($data['manual_items_description']);
    $pdf = $this->get(route('projects.protocols.pdf', [$this->project, $protocol]));
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
    if ($path = getenv('MANUAL_PROTOCOL_PDF_QA')) {
        file_put_contents($path, $pdf->getContent());
    }
    $this->post(route('projects.protocols.store', $this->project), array_replace($data, ['manual_items_description' => '']))->assertSessionHasErrors('manual_items_description');
    $this->put(route('projects.protocols.update', [$this->project, $protocol]), array_replace($this->data, ['revision' => 1, 'items_mode' => 'detailed']))->assertSessionHasNoErrors();
    expect($protocol->fresh()->manual_items_description)->toBeNull()->and($protocol->fresh()->items)->toHaveCount(1);
    $this->put(route('projects.protocols.update', [$this->project, $protocol]), array_replace($data, ['revision' => 2]))->assertSessionHasNoErrors();
    expect($protocol->fresh()->items)->toBe([]);
});

test('protocol number uses project suffix and avoids collisions without renumbering issued protocols', function () {
    $this->post(route('projects.protocols.store', $this->project), $this->data)->assertSessionHasNoErrors();
    $first = ProjectProtocol::firstOrFail();
    expect($first->number)->toBe('PO/014/'.now()->year.'/0001');
    $other = Project::create(['number' => 'FIRMA_PR_20260921_014', 'name' => 'Inny projekt', 'manager_id' => $this->admin->id, 'status' => 'active']);
    $this->post(route('projects.protocols.store', $other), $this->data)->assertSessionHasNoErrors();
    expect(ProjectProtocol::latest('id')->first()->number)->toBe('PO/014/'.now()->year.'/0002');
    $this->project->update(['number' => 'FIRMA_PR_20260921_004']);
    $this->post(route('projects.protocols.store', $this->project), $this->data)->assertSessionHasNoErrors();
    expect(ProjectProtocol::latest('id')->first()->number)->toBe('PO/004/'.now()->year.'/0001')
        ->and($first->fresh()->number)->toBe('PO/014/'.now()->year.'/0001');
    $this->put(route('projects.protocols.update', [$this->project, $first]), array_replace($this->data, ['revision' => 1]))->assertSessionHasNoErrors();
    expect($first->fresh()->number)->toBe('PO/014/'.now()->year.'/0001');
    $this->project->update(['number' => 'Projekt bez cyfr']);
    expect($this->project->protocolProjectReference())->toBe('projekt-bez-cyfr');
});

test('project protocols save totals snapshots and render branded pdf with signatures', function () {
    CompanySettings::first()->update(['logo_data' => base64_encode(file_get_contents(public_path('Logo2.png'))), 'logo_mime' => 'image/png']);
    $this->get(route('projects.protocols.create', $this->project))->assertOk()->assertSee('Przedstawiciele dostawcy');
    $this->post(route('projects.protocols.store', $this->project), $this->data)->assertRedirect()->assertSessionHasNoErrors();
    $protocol = ProjectProtocol::firstOrFail();
    expect($protocol->totals())->toBe(['net' => 246912, 'vat' => 56790, 'gross' => 303702]);
    CompanySettings::first()->update(['name' => 'Zmieniona nazwa']);
    $this->supplier->update(['name' => 'Zmieniony dostawca', 'postcode' => '99-999']);
    expect($protocol->issuer_snapshot['name'])->toBe('Firma testowa')->and($protocol->supplier_snapshot['name'])->toBe('Przykładowy dostawca Sp. z o.o.');
    expect($protocol->supplier_snapshot['postcode'])->toBe('40-020');
    expect(view('projects.protocols.pdf', compact('protocol'))->render())->toContain('40-020 Katowice')->not->toContain('99-999');
    $this->get(route('projects.show', [$this->project, 'tab' => 'protocols']))->assertOk()->assertSee($protocol->number)->assertSee('Protokoły odbioru dostawców');
    $this->get(route('projects.protocols.edit', [$this->project, $protocol]))->assertOk();
    $response = $this->get(route('projects.protocols.pdf', [$this->project, $protocol]));
    $response->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr($response->getContent(), 0, 4))->toBe('%PDF');
    if ($path = getenv('PROTOCOL_PDF_QA')) {
        file_put_contents($path, $response->getContent());
    }
});

test('protocols reject clients invalid decisions forged totals and stale edits', function () {
    $client = Company::create(['name' => 'Client', 'company_type' => 'client']);
    $this->post(route('projects.protocols.store', $this->project), array_replace($this->data, ['supplier_company_id' => $client->id]))->assertSessionHasErrors('supplier_company_id');
    $this->post(route('projects.protocols.store', $this->project), array_replace($this->data, ['outcome' => 'rejected', 'invoice_decision' => 'yes']))->assertSessionHasErrors('invoice_decision');
    $data = $this->data;
    $data['items'][0]['net_cents'] = 1;
    $this->post(route('projects.protocols.store', $this->project), $data)->assertRedirect()->assertSessionHasNoErrors();
    $protocol = ProjectProtocol::firstOrFail();
    expect($protocol->totals()['net'])->toBe(246912);
    $data['revision'] = 1;
    $this->put(route('projects.protocols.update', [$this->project, $protocol]), $data)->assertRedirect();
    expect($protocol->fresh()->revision)->toBe(2);
    $this->put(route('projects.protocols.update', [$this->project, $protocol]), $data)->assertStatus(409);
    $this->post(route('projects.protocols.store', $this->project), array_replace($this->data, ['use_signature' => 1]))->assertSessionHasErrors('use_signature');
});

test('protocol access requires project membership and separate permission and rejects mismatched project', function () {
    $this->post(route('projects.protocols.store', $this->project), $this->data);
    $protocol = ProjectProtocol::firstOrFail();
    $other = Project::create(['number' => 'OTHER', 'name' => 'Other', 'status' => 'active']);
    $this->get(route('projects.protocols.pdf', [$other, $protocol]))->assertNotFound();
    $this->get(route('projects.protocols.copy', [$other, $protocol]))->assertNotFound();
    $member = User::factory()->create();
    $role = Role::findOrCreate('protocol-reader');
    $role->givePermissionTo('projects.view');
    $member->assignRole($role);
    $this->project->members()->attach($member);
    $this->actingAs($member)->get(route('projects.protocols.pdf', [$this->project, $protocol]))->assertForbidden();
    $member->givePermissionTo('projects.protocols.view');
    $this->get(route('projects.protocols.pdf', [$this->project, $protocol]))->assertOk();
    $this->get(route('projects.protocols.edit', [$this->project, $protocol]))->assertForbidden();
    $this->get(route('projects.protocols.copy', [$this->project, $protocol]))->assertForbidden();
    $member->givePermissionTo('projects.protocols.manage');
    $this->get(route('projects.protocols.create', $other))->assertForbidden();
});

test('copy opens a new unsigned protocol and saving gives it a separate number', function () {
    $this->post(route('projects.protocols.store', $this->project), $this->data);
    $source = ProjectProtocol::firstOrFail();
    $source->update(['signature_data' => 'old-signature', 'revision' => 4]);
    $response = $this->get(route('projects.protocols.copy', [$this->project, $source]));
    $response->assertOk()->assertSee('Kopia protokołu')->assertSee(route('projects.protocols.store', $this->project), false);
    $copy = $response->viewData('protocol');
    expect($copy->exists)->toBeFalse()->and($copy->number)->toBeNull()
        ->and($copy->signature_data)->toBeNull()->and($copy->remedy_deadline)->toBeNull()
        ->and($copy->invoice_decision)->toBe('no')->and($copy->items)->toBe($source->items)
        ->and($copy->description)->toBe($source->description)->and(ProjectProtocol::count())->toBe(1);
    $data = array_replace($this->data, $copy->only(array_keys($this->data)));
    $data['revision'] = 0;
    $data['acceptance_date'] = $copy->acceptance_date->toDateString();
    $this->post(route('projects.protocols.store', $this->project), $data)->assertSessionHasNoErrors()->assertRedirect();
    $saved = ProjectProtocol::latest('id')->firstOrFail();
    expect($saved->number)->not->toBe($source->number)->and($saved->revision)->toBe(1)
        ->and($saved->signature_data)->toBeNull()->and($source->fresh()->signature_data)->toBe('old-signature');
});

test('pdf filename contains protocol number and safe bounded title for preview and download', function () {
    $this->post(route('projects.protocols.store', $this->project), $this->data);
    $protocol = ProjectProtocol::firstOrFail();
    $protocol->update(['title' => "Odbiór pomp / próba: 2\nNowa linia"]);
    $filename = $protocol->pdfFilename();
    expect($filename)->toBe(str_replace('/', '-', $protocol->number).' - Odbior pomp - proba- 2 Nowa linia.pdf');
    foreach ([0, 1] as $download) {
        $response = $this->get(route('projects.protocols.pdf', [$this->project, $protocol, 'download' => $download]));
        $response->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain($filename);
    }
    $protocol->title = str_repeat('Zażółć / "<>:?*', 1000);
    expect(strlen($protocol->pdfFilename()))->toBeLessThan(200);
    expect(preg_match('/[\\\\\/<>:"|?*\r\n]/', $protocol->pdfFilename()))->toBe(0);
});

test('client acceptance uses the project customer and produces a signed-off works form without supplier prices', function () {
    $client = Company::create(['company_type' => 'client', 'name' => 'Odbiorca prac', 'status' => 'active', 'address' => '16 Lipca 14', 'postcode' => '41-506', 'city' => 'Chorzów']);
    $this->project->update(['company_id' => $client->id]);
    $create = route('projects.protocols.create', [$this->project, 'direction' => 'client']);
    $this->get($create)->assertOk()->assertSee('Odbiorca prac')->assertSee('Opis wykonanych prac')
        ->assertSee('Odbierający po stronie klienta')->assertDontSee('Czy dostawca może wystawić fakturę?');
    $data = array_replace($this->data, ['direction' => 'client', 'title' => 'Odbiór instalacji', 'description' => 'Montaż i uruchomienie instalacji', 'receiver_name' => 'Jan Kowalski, Maria Wiśniewska']);
    $store = route('projects.protocols.store', $this->project);
    $this->from($create)->post($store, array_replace($data, ['reference' => '']))->assertSessionHasErrors('reference');
    $this->post($store, $data)->assertSessionHasNoErrors()->assertRedirect();
    $protocol = ProjectProtocol::sole();
    expect($protocol->direction)->toBe('client')->and($protocol->number)->toStartWith('POK/')
        ->and($protocol->supplier_company_id)->toBeNull()->and($protocol->items)->toBe([])
        ->and($protocol->invoice_conditions)->toBeNull()->and($protocol->client_snapshot['name'])->toBe($client->name);
    expect($protocol->client_snapshot['postcode'])->toBe('41-506');
    $client->update(['name' => 'Zmieniona nazwa klienta', 'postcode' => '99-999']);
    $this->get(route('projects.show', [$this->project, 'tab' => 'protocols']))->assertOk()
        ->assertSee('Odbiór od dostawcy')->assertSee('Odbiór u klienta')->assertSee('Odbiorca prac');
    $html = view('projects.protocols.pdf', compact('protocol'))->render();
    expect($html)->toContain('<h1 class="text">Odbiór instalacji</h1>', 'Odbiorca prac', 'Jan Kowalski, Maria Wiśniewska', 'ZAM/2026/128', '41-506 Chorzów')
        ->not->toContain('Cena netto', 'Fakturowanie:', 'Protokół odbioru prac u klienta');
    $pdf = route('projects.protocols.pdf', [$this->project, $protocol]);
    $this->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('projects.protocols.copy', [$this->project, $protocol]))->assertOk()->assertSee('value="client"', false);
    $this->put(route('projects.protocols.update', [$this->project, $protocol]), array_replace($data, ['direction' => 'supplier', 'revision' => 1]))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($protocol->refresh()->direction)->toBe('client')->and($protocol->client_snapshot['name'])->toBe('Odbiorca prac');
    $other = Project::create(['number' => 'CLIENT-OTHER', 'name' => 'Inny projekt', 'status' => 'active']);
    $this->get(route('projects.protocols.pdf', [$other, $protocol]))->assertNotFound();
});

test('client acceptance requires a client assigned to the project', function () {
    $this->post(route('projects.protocols.store', $this->project), array_replace($this->data, ['direction' => 'client']))
        ->assertSessionHasErrors('reference');
    expect(ProjectProtocol::count())->toBe(0);
});

test('both protocol forms keep title and save controls inside the form card', function () {
    foreach (['client', 'supplier'] as $direction) {
        $response = $this->get(route('projects.protocols.create', [$this->project, 'direction' => $direction]))->assertOk();
        $dom = new DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new DOMXPath($dom);
        $form = '//div[@class="protocol-card"]/form';
        foreach (['title', 'remedy_deadline'] as $field) {
            expect($xpath->query($form.'/div[@class="protocol-grid"]//input[@name="'.$field.'"]')->length)->toBe(1);
        }
        expect($xpath->query($form.'//div[@data-people-rows]/*/*[@name="receivers[]"]')->length)->toBe(1);
        expect($xpath->query($form.'//div[@data-people-rows]/*/*[@name="representatives[]"]')->length)->toBe(1);
        expect($xpath->query($form.'/div[@class="protocol-actions"]/button')->length)->toBe(1);
    }
});

test('protocol deletion is scoped and never reuses issued numbers', function () {
    $store = route('projects.protocols.store', $this->project);
    $this->post($store, $this->data)->assertSessionHasNoErrors();
    $protocol = ProjectProtocol::sole();
    $other = Project::create(['number' => 'DELETE-OTHER', 'name' => 'Inny projekt', 'status' => 'active']);
    $this->delete(route('projects.protocols.destroy', [$other, $protocol]))->assertNotFound();
    $destroy = route('projects.protocols.destroy', [$this->project, $protocol]);
    $reader = User::factory()->create();
    $role = Role::findOrCreate('protocol-delete-reader');
    $role->givePermissionTo('projects.view', 'projects.protocols.view');
    $reader->assignRole($role);
    $this->project->members()->attach($reader);
    $this->actingAs($reader)->delete($destroy)->assertForbidden();
    $this->actingAs($this->admin)->delete($destroy)->assertRedirect(route('projects.show', [$this->project, 'tab' => 'protocols']));
    $this->assertSoftDeleted($protocol);
    $this->get(route('projects.protocols.pdf', [$this->project, $protocol]))->assertNotFound();
    $this->post($store, $this->data)->assertSessionHasNoErrors();
    expect(ProjectProtocol::sole()->number)->not->toBe($protocol->number);
});

test('undated protocols leave a blank date for handwriting in the PDF', function () {
    $client = Company::create(['company_type' => 'client', 'name' => 'Klient', 'status' => 'active']);
    $this->project->update(['company_id' => $client->id]);
    foreach (['supplier', 'client'] as $direction) {
        $data = array_replace($this->data, ['direction' => $direction, 'acceptance_date' => '']);
        $this->post(route('projects.protocols.store', $this->project), $data)->assertSessionHasNoErrors();
        $protocol = ProjectProtocol::where('direction', $direction)->sole();
        expect($protocol->acceptance_date)->toBeNull();
        expect(view('projects.protocols.pdf', compact('protocol'))->render())->toContain('Data odbioru: ................................');
        $this->get(route('projects.protocols.pdf', [$this->project, $protocol]))->assertOk();
    }
    $this->get(route('projects.show', [$this->project, 'tab' => 'protocols']))->assertOk();
});

test('both protocols accept multiple people or blank signatures and hide the printed revision', function () {
    $customer = Company::create(['company_type' => 'client', 'name' => 'Klient', 'status' => 'active']);
    $this->project->update(['company_id' => $customer->id]);
    $first = User::factory()->create(['is_active' => true]);
    $second = User::factory()->create(['is_active' => true]);
    $store = route('projects.protocols.store', $this->project);
    foreach (['client', 'supplier'] as $direction) {
        $internal = [$first->name, $second->name];
        $external = ['Alicja Testowa', 'Tomasz Testowy'];
        [$receivers, $representatives] = $direction === 'client' ? [$external, $internal] : [$internal, $external];
        $data = array_replace($this->data, ['direction' => $direction, 'acceptance_date' => '', 'receivers' => $receivers, 'representatives' => $representatives]);
        $this->post($store, $data)->assertSessionHasNoErrors();
        $protocol = ProjectProtocol::where('direction', $direction)->sole();
        expect($protocol->peopleNames('receiver_name'))->toBe($receivers)
            ->and($protocol->peopleNames('supplier_representative'))->toBe($representatives);
        $pdf = view('projects.protocols.pdf', compact('protocol'))->render();
        expect($pdf)->toContain(' – Odbiór etapu prac', 'Data odbioru: ................................', ...array_merge($receivers, $representatives))
            ->not->toContain('Wersja', 'wersja');
        $this->put(route('projects.protocols.update', [$this->project, $protocol]), array_replace($data, ['revision' => 1, 'receivers' => [''], 'representatives' => ['']]))->assertSessionHasNoErrors()->assertRedirect();
        expect($protocol->fresh()->peopleNames('receiver_name'))->toBe([])
            ->and($protocol->fresh()->peopleNames('supplier_representative'))->toBe([]);
    }
});
