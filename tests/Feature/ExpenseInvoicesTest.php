<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\ExpenseInvoice;
use App\Models\Project;
use App\Models\User;
use App\Services\UserPermissions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function expenseUser(bool $accounting = false): User
{
    $user = User::factory()->create();
    $role = Role::findOrCreate('expense_employee');
    $role->givePermissionTo(Permission::findOrCreate('expenses.use'));
    $user->assignRole($role);
    if ($accounting) {
        $user->givePermissionTo(Permission::findOrCreate('expenses.accounting'));
    }
    app(UserPermissions::class)->initialize($user);

    return $user;
}

function expenseData(array $changes = []): array
{
    return $changes + ['purchase_date' => '2026-10-23', 'invoice_number' => 'FV/23/2026', 'supplier_name' => 'Sklep testowy', 'payment_method' => 'unknown', 'payment_source' => 'unknown', 'payment_status' => 'unknown'];
}

function expenseRecord(User $owner, array $changes = []): ExpenseInvoice
{
    return ExpenseInvoice::create(expenseData($changes) + ['owner_id' => $owner->id, 'owner_name' => $owner->name, 'created_by' => $owner->id]);
}

beforeEach(function () {
    CompanySettings::create(['name' => 'PRINŻ test', 'enabled_modules' => ['expenses']]);
    Http::preventStrayRequests();
});

test('invoice workflow signals accounting and requires the owner to confirm settlement', function () {
    $owner = expenseUser();
    $accountant = expenseUser(true);
    $other = expenseUser();
    expenseRecord($owner);
    $this->actingAs($accountant)->getJson(route('expenses.pending'))->assertJsonPath('count', 0);
    $this->actingAs($owner)->post(route('expenses.store'), expenseData(['invoice_number' => 'NEW-WORKFLOW', 'payment_method' => 'cash', 'payment_source' => 'personal', 'payment_status' => 'paid', 'gross_amount' => '123', 'paid_by' => $owner->name]))->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::where('invoice_number', 'NEW-WORKFLOW')->sole();
    expect($invoice->workflow_status)->toBe('new');
    $this->actingAs($accountant)->getJson(route('expenses.pending'))->assertJsonPath('count', 1);
    $this->get(route('expenses.index', ['tab' => 'all', 'workflow' => 'pending', 'table_sort' => 'workflow_status']))->assertOk()->assertSee('NEW-WORKFLOW');
    expect($invoice->fresh()->workflow_status)->toBe('new');
    $this->get(route('expenses.edit', $invoice))->assertOk()->assertSee('Odczytana');
    $this->getJson(route('expenses.pending'))->assertJsonPath('count', 0);
    $invoice->update(['payment_status' => 'unpaid', 'paid_by' => null]);
    $this->post(route('expenses.workflow', $invoice), [
        'action' => 'settled',
        'revision' => $invoice->fresh()->revision,
        'settlement_method' => 'none',
    ])->assertSessionHasNoErrors();
    expect($invoice->fresh()->workflow_status)->toBe('settled')
        ->and($invoice->fresh()->settlement_amount)->toBe('0.00')
        ->and($invoice->fresh()->payment_status)->toBe('unpaid');
    $this->actingAs($other)->getJson(route('expenses.pending'))->assertJsonPath('count', 0);
    $this->post(route('expenses.workflow', $invoice), ['action' => 'closed', 'revision' => $invoice->fresh()->revision])->assertForbidden();
    $this->actingAs($owner)->getJson(route('expenses.pending'))->assertJsonPath('count', 1);
    $this->post(route('expenses.workflow', $invoice), ['action' => 'disputed', 'revision' => $invoice->fresh()->revision, 'note' => 'Kwota do sprawdzenia'])->assertSessionHasNoErrors();
    $this->actingAs($accountant)->getJson(route('expenses.pending'))->assertJsonPath('count', 1);
    $this->post(route('expenses.workflow', $invoice), ['action' => 'returned', 'revision' => $invoice->fresh()->revision, 'note' => 'Uzupełnij koszt'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->put(route('expenses.update', $invoice), expenseData(['revision' => $invoice->fresh()->revision, 'cost_center' => 'Budowa', 'gross_amount' => '123', 'payment_method' => 'cash', 'payment_source' => 'personal', 'payment_status' => 'paid', 'paid_by' => $owner->name]))->assertSessionHasNoErrors();
    expect($invoice->fresh()->workflow_status)->toBe('new');
    $this->actingAs($accountant)->get(route('expenses.edit', $invoice))->assertOk();
    $this->post(route('expenses.workflow', $invoice), ['action' => 'settled', 'revision' => $invoice->fresh()->revision, 'settlement_method' => 'advance', 'settlement_amount' => '123'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->post(route('expenses.workflow', $invoice), ['action' => 'closed', 'revision' => $invoice->fresh()->revision])->assertSessionHasNoErrors();
    $this->actingAs($accountant)->get(route('expenses.index', ['tab' => 'all', 'workflow' => 'closed', 'table_sort' => 'workflow_status']))
        ->assertOk()->assertSee('class="exp-badge exp-badge-success">Rozliczono</span>', false);
    expect(array_column($invoice->fresh()->workflow_history, 'status'))->toBe(['new', 'read', 'settled', 'disputed', 'returned', 'new', 'read', 'settled', 'closed']);
    $this->getJson(route('expenses.pending'))->assertJsonPath('count', 0);
});

test('employees create only their own invoices and cannot forge ownership settlement or accounting data', function () {
    $user = expenseUser();
    $other = expenseUser();
    $this->actingAs($user)->post(route('expenses.store'), expenseData(['owner_id' => $other->id, 'created_by' => $other->id, 'is_unassigned' => true, 'settled_at' => now(), 'accounting_note' => 'forged']))->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::firstOrFail();
    expect($invoice->owner_id)->toBe($user->id)->and($invoice->created_by)->toBe($user->id)->and($invoice->is_unassigned)->toBeFalse()->and($invoice->settled_at)->toBeNull()->and($invoice->accounting_note)->toBeNull();
    $this->assertDatabaseMissing('activity_logs', ['auditable_type' => ExpenseInvoice::class]);
    $foreign = expenseRecord($other, ['invoice_number' => 'PRIVATE-OTHER']);
    $this->get(route('expenses.index'))->assertOk()->assertSee('FV/23/2026')->assertDontSee('PRIVATE-OTHER');
    $this->get(route('expenses.edit', $foreign))->assertNotFound();
    $this->put(route('expenses.update', $foreign), expenseData(['revision' => 1]))->assertForbidden();
    $this->get(route('expenses.index', ['tab' => 'all']))->assertForbidden();
});

test('accounting publishes only chosen invoices and claiming atomically hides them from colleagues', function () {
    $finance = expenseUser(true);
    $first = expenseUser();
    $second = expenseUser();
    $this->actingAs($finance)->post(route('expenses.store'), expenseData(['accounting_entry' => 1, 'owner_id' => null, 'accounting_note' => 'Poufne księgowość']))->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::firstOrFail();
    expect($invoice->is_unassigned)->toBeTrue()->and($invoice->owner_id)->toBeNull();
    foreach ([$first, $second] as $employee) {
        $this->actingAs($employee)->get(route('expenses.index', ['tab' => 'pool']))->assertOk()->assertSee('FV/23/2026');
        $this->get(route('expenses.edit', $invoice))->assertOk()->assertSee('>Moja</button>', false)->assertDontSee('Poufne księgowość');
        $this->put(route('expenses.update', $invoice), expenseData(['revision' => 1]))->assertForbidden();
    }
    $this->actingAs($first)->post(route('expenses.claim', $invoice), ['confirm' => 1, 'owner_id' => $second->id])->assertSessionHas('success');
    expect($invoice->fresh()->owner_id)->toBe($first->id)->and($invoice->fresh()->is_unassigned)->toBeFalse();
    $this->actingAs($second)->post(route('expenses.claim', $invoice), ['confirm' => 1])->assertStatus(409);
    $this->get(route('expenses.edit', $invoice))->assertNotFound();
    $this->get(route('expenses.index', ['tab' => 'pool']))->assertDontSee('FV/23/2026');
    $this->actingAs($finance)->get(route('expenses.index', ['tab' => 'all']))->assertSee('FV/23/2026');
});

test('claim confirmation and stale edit protection prevent accidental ownership or data overwrite', function () {
    $user = expenseUser();
    $invoice = expenseRecord($user);
    $this->actingAs($user)->post(route('expenses.claim', $invoice))->assertSessionHasErrors('confirm');
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => 1, 'description' => 'Pierwsza zmiana']))->assertSessionHasNoErrors();
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => 1, 'description' => 'Stary formularz']))->assertStatus(409);
    expect($invoice->fresh()->description)->toBe('Pierwsza zmiana');
});

test('only accounting can settle complete assigned invoices and settled data is immutable', function () {
    $user = expenseUser();
    $finance = expenseUser(true);
    $invoice = expenseRecord($user);
    $this->actingAs($user)->post(route('expenses.settle', $invoice), ['confirm' => 1, 'revision' => 1])->assertForbidden();
    $this->actingAs($finance)->post(route('expenses.settle', $invoice), ['confirm' => 1, 'revision' => 1])->assertStatus(422);
    $invoice->update(['gross_amount' => 100, 'payment_method' => 'card', 'payment_source' => 'personal', 'payment_status' => 'paid', 'paid_by' => $user->name]);
    $this->post(route('expenses.settle', $invoice), ['confirm' => 1, 'revision' => 1])->assertSessionHas('success');
    expect($invoice->fresh()->settled_by)->toBe($finance->id);
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => 2, 'gross_amount' => 200]))->assertForbidden();
    $this->actingAs($user)->get(route('expenses.edit', $invoice))->assertOk()->assertSee('zamknięta do edycji');
});

test('deleted owners do not publish previously private invoices to the shared pool', function () {
    $owner = expenseUser();
    $other = expenseUser();
    $invoice = expenseRecord($owner, ['invoice_number' => 'DELETED-PRIVATE']);
    $owner->forceDelete();
    expect($invoice->fresh()->owner_id)->toBeNull()->and($invoice->fresh()->is_unassigned)->toBeFalse();
    $this->actingAs($other)->get(route('expenses.index', ['tab' => 'pool']))->assertDontSee('DELETED-PRIVATE');
    $this->get(route('expenses.edit', $invoice))->assertNotFound();
});

test('server sorting filters and pagination preserve own and shared access boundaries', function () {
    $user = expenseUser();
    $other = expenseUser();
    for ($i = 1; $i <= 35; $i++) {
        expenseRecord($user, ['invoice_number' => sprintf('OWN-%02d', $i), 'gross_amount' => $i]);
    }
    expenseRecord($other, ['invoice_number' => 'PRIVATE-SECRET', 'gross_amount' => 0]);
    $response = $this->actingAs($user)->get(route('expenses.index', ['table_sort' => 'gross_amount', 'table_direction' => 'asc', 'month' => '2026-10']));
    $response->assertOk()->assertSeeInOrder(['OWN-01', 'OWN-02', 'OWN-30'])->assertDontSee('OWN-31')->assertDontSee('PRIVATE-SECRET')->assertSee('data-server-sort', false);
    $this->get(route('expenses.index', ['table_sort' => 'gross_amount', 'table_direction' => 'desc']))->assertSeeInOrder(['OWN-35', 'OWN-34', 'OWN-33']);
    $this->get(route('expenses.index', ['table_sort' => 'gross_amount desc; drop table users', 'table_direction' => 'bogus']))->assertOk();
    $this->get(route('expenses.index', ['month' => '2026-09']))->assertDontSee('OWN-01');
});

test('disabled modules and client accounts cannot access records or OCR', function () {
    $user = expenseUser();
    CompanySettings::first()->update(['enabled_modules' => []]);
    $this->actingAs($user)->get(route('expenses.index'))->assertForbidden();
    CompanySettings::first()->update(['enabled_modules' => ['expenses']]);
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->givePermissionTo('expenses.use');
    $this->actingAs($client)->get(route('expenses.index'))->assertForbidden();
    $this->postJson(route('expenses.scan'))->assertForbidden();
    Http::assertNothingSent();
});

test('photo extraction only returns reviewed fields deletes the upload and never creates an invoice', function () {
    Storage::fake('local');
    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['text' => json_encode(['invoice_number' => 'FV/PHOTO', 'wz_number' => 'WZ/123', 'purchase_date' => '2026-10-22', 'supplier_name' => 'Odczytany dostawca', 'supplier_nip' => '1234567890', 'notes' => 'Sprawdź datę', 'owner_id' => 999, 'payment_status' => 'paid'])]]])]);
    $photo = UploadedFile::fake()->image('wz.jpg');
    $path = $photo->getRealPath();
    $this->actingAs(expenseUser())->postJson(route('expenses.scan'), ['photo' => $photo])->assertOk()->assertJsonPath('proposal.invoice_number', 'FV/PHOTO')->assertJsonMissingPath('proposal.owner_id')->assertJsonPath('proposal.payment_status', null);
    expect(is_file($path))->toBeFalse();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
    $this->assertDatabaseCount('expense_invoices', 0);
    Http::assertSentCount(1);
    expect(DB::table('expense_scan_reads')->first()->result)->not->toContain('base64', 'test-key');
});

test('OCR failure and missing configuration preserve manual entry and never leak provider contents', function () {
    $user = expenseUser();
    config(['services.anthropic.key' => null]);
    $this->actingAs($user)->postJson(route('expenses.scan'), ['photo' => UploadedFile::fake()->image('wz.jpg')])->assertStatus(422);
    Http::assertNothingSent();
    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'secret provider data'], 500)]);
    $photo = UploadedFile::fake()->image('failed.png');
    $path = $photo->getRealPath();
    $this->postJson(route('expenses.scan'), ['photo' => $photo])->assertStatus(422)->assertDontSee('secret provider data');
    expect(is_file($path))->toBeFalse();
    $this->post(route('expenses.store'), expenseData())->assertSessionHasNoErrors();
});

test('amount validation never invents net values or accepts net greater than gross', function () {
    $this->actingAs(expenseUser())->post(route('expenses.store'), expenseData(['gross_amount' => '123.45', 'net_amount' => null]))->assertSessionHasNoErrors();
    expect(ExpenseInvoice::firstOrFail()->net_amount)->toBeNull();
    $this->post(route('expenses.store'), expenseData(['gross_amount' => '100', 'net_amount' => '200']))->assertSessionHasErrors('gross_amount');
});

test('every register data column accepts both sorting directions without widening access', function () {
    $owner = expenseUser();
    $private = expenseRecord(expenseUser(), ['invoice_number' => 'HIDDEN-SORT']);
    expenseRecord($owner, ['invoice_number' => 'OWN-SORT']);
    $this->actingAs($owner);
    foreach (['id', 'purchase_date', 'invoice_number', 'wz_number', 'ksef_number', 'supplier_name', 'net_amount', 'gross_amount', 'owner_name', 'payment_method', 'payment_source', 'payment_status', 'paid_by', 'cost_center', 'description', 'status'] as $column) {
        foreach (['asc', 'desc'] as $direction) {
            $this->get(route('expenses.index', ['table_sort' => $column, 'table_direction' => $direction]))->assertOk()->assertSee('OWN-SORT')->assertDontSee($private->invoice_number);
        }
    }
});

test('repeated identical photos reuse the extraction and daily budget blocks new paid analysis', function () {
    config(['services.anthropic.key' => 'test-key']);
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['text' => '{"invoice_number":"FV/CACHED"}']]])]);
    $user = expenseUser();
    $photo = UploadedFile::fake()->image('first.jpg');
    $bytes = file_get_contents($photo->getRealPath());
    $this->actingAs($user)->postJson(route('expenses.scan'), ['photo' => $photo])->assertOk();
    $copy = UploadedFile::fake()->createWithContent('copy.jpg', $bytes);
    $this->postJson(route('expenses.scan'), ['photo' => $copy])->assertOk()->assertJsonPath('proposal.invoice_number', 'FV/CACHED');
    Http::assertSentCount(1);
    for ($i = 0; $i < 9; $i++) {
        DB::table('expense_scan_reads')->insert(['user_id' => $user->id, 'fingerprint' => hash('sha256', 'budget-'.$i), 'created_at' => now()]);
    }
    $this->postJson(route('expenses.scan'), ['photo' => UploadedFile::fake()->image('new.jpg', 2, 2)])->assertStatus(422);
    Http::assertSentCount(1);
});

test('manual buyers remain private to accounting and are preserved during editing', function () {
    $finance = expenseUser(true);
    $employee = expenseUser();
    $this->actingAs($finance)->post(route('expenses.store'), expenseData(['accounting_entry' => 1, 'owner_mode' => 'manual', 'owner_name' => 'Kupujący spoza bazy']))->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::firstOrFail();
    expect($invoice->owner_id)->toBeNull()->and($invoice->owner_name)->toBe('Kupujący spoza bazy')->and($invoice->is_unassigned)->toBeFalse();
    $this->get(route('expenses.edit', $invoice))->assertOk()->assertSee('Kupujący spoza bazy')->assertSee('Wpisz ręcznie');
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => $invoice->fresh()->revision, 'owner_mode' => 'manual', 'owner_name' => 'Poprawiony kupujący']))->assertSessionHasNoErrors();
    expect($invoice->fresh()->owner_name)->toBe('Poprawiony kupujący');
    $this->actingAs($employee)->get(route('expenses.index', ['tab' => 'pool']))->assertDontSee('FV/23/2026');
    $this->get(route('expenses.edit', $invoice))->assertNotFound();
});

test('accounting closes invoices through payment status with inline validation and revision protection', function () {
    $finance = expenseUser(true);
    $buyer = expenseUser();
    $invoice = expenseRecord($buyer);
    $data = expenseData(['revision' => 1, 'owner_mode' => 'user', 'owner_id' => $buyer->id, 'payment_status' => 'settled']);
    $this->actingAs($finance)->from(route('expenses.edit', $invoice))->put(route('expenses.update', $invoice), $data)
        ->assertRedirect(route('expenses.edit', $invoice))->assertSessionHasErrors(['gross_amount', 'payment_method', 'payment_source', 'paid_by']);
    expect($invoice->fresh()->settled_at)->toBeNull();
    $complete = array_replace($data, ['gross_amount' => '123.00', 'net_amount' => '100.00', 'vat_rate' => '23', 'payment_method' => 'card', 'payment_source' => 'company', 'paid_by' => $finance->name]);
    $this->put(route('expenses.update', $invoice), $complete)->assertSessionHasNoErrors();
    expect($invoice->fresh()->payment_status)->toBe('settled')->and($invoice->fresh()->settled_by)->toBe($finance->id)->and($invoice->fresh()->settled_at)->not->toBeNull();
    $this->put(route('expenses.update', $invoice), array_replace($complete, ['revision' => 2]))->assertForbidden();
    $employee = expenseUser();
    $own = expenseRecord($employee);
    $this->actingAs($employee)->put(route('expenses.update', $own), $complete)->assertForbidden();
    expect($own->fresh()->settled_at)->toBeNull();
});

test('dynamic filtering searches all accessible rows and returns only table results', function () {
    $owner = expenseUser();
    $other = expenseUser();
    expenseRecord($owner, ['invoice_number' => 'OWN-DYNAMIC', 'description' => 'Sprężarka unikalna']);
    expenseRecord($other, ['invoice_number' => 'PRIVATE-DYNAMIC', 'description' => 'Sprężarka unikalna']);
    $this->actingAs($owner)->withHeader('X-Expense-Results', '1')->get(route('expenses.index', ['search' => 'Sprężarka', 'table_sort' => 'gross_amount', 'table_direction' => 'asc']))
        ->assertOk()->assertSee('OWN-DYNAMIC')->assertDontSee('PRIVATE-DYNAMIC')->assertDontSee('<html', false)->assertSee('Edytuj');
});

test('simple entry requires date and gross and only links accessible projects', function () {
    CompanySettings::firstOrFail()->update(['enabled_modules' => ['expenses', 'projects']]);
    $owner = expenseUser();
    $other = expenseUser();
    $company = Company::create(['name' => 'Klient projektu']);
    $own = Project::create(['name' => 'Dostępny projekt', 'number' => 'P-1', 'manager_id' => $owner->id, 'created_by' => $owner->id, 'company_id' => $company->id, 'status' => 'active']);
    $private = Project::create(['name' => 'Ukryty projekt', 'number' => 'P-2', 'manager_id' => $other->id, 'created_by' => $other->id, 'company_id' => $company->id, 'status' => 'active']);
    $this->actingAs($owner)->get(route('expenses.create'))->assertOk()->assertSee('Dostępny projekt')->assertDontSee('Ukryty projekt')->assertDontSee('name="supplier_name"', false);
    $data = ['simple_entry' => 1, 'payment_choice' => 'personal'];
    $this->post(route('expenses.store'), $data)->assertSessionHasErrors(['purchase_date', 'gross_amount']);
    $data += ['purchase_date' => '2026-11-13', 'gross_amount' => '123.45'];
    $this->post(route('expenses.store'), $data + ['project_id' => $private->id])->assertSessionHasErrors('project_id');
    $this->post(route('expenses.store'), $data + ['project_id' => $own->id, 'workflow_status' => 'closed'])->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::sole();
    expect($invoice->project_id)->toBe($own->id)->and($invoice->paid_by)->toBe($owner->name)->and($invoice->workflow_status)->toBe('new')->and($invoice->invoice_number)->toBeNull();
    $this->put(route('expenses.update', $invoice), array_replace($data, ['revision' => $invoice->revision, 'payment_choice' => 'unpaid', 'project_id' => null, 'cost_center' => 'Magazyn']))->assertSessionHasNoErrors();
    expect($invoice->fresh()->project_id)->toBeNull()->and($invoice->fresh()->cost_center)->toBe('Magazyn')->and($invoice->fresh()->payment_status)->toBe('unpaid');
});

test('payment sorting matches the displayed closed status for older settled invoices', function () {
    $owner = expenseUser();
    expenseRecord($owner, ['invoice_number' => 'SORT-PAID', 'payment_status' => 'paid']);
    expenseRecord($owner, ['invoice_number' => 'SORT-CLOSED', 'payment_status' => 'paid', 'settled_at' => now()]);
    $this->actingAs($owner)->get(route('expenses.index', ['table_sort' => 'payment_status', 'table_direction' => 'asc']))
        ->assertOk()->assertSeeInOrder(['SORT-PAID', 'SORT-CLOSED']);
    $this->get(route('expenses.index', ['table_sort' => 'payment_status', 'table_direction' => 'desc']))
        ->assertOk()->assertSeeInOrder(['SORT-CLOSED', 'SORT-PAID']);
});

test('employees can delete only their own open invoices with confirmation and a current revision', function () {
    $owner = expenseUser();
    $other = expenseUser();
    $invoice = expenseRecord($owner, ['invoice_number' => 'DELETE-OWN']);
    $foreign = expenseRecord($other);
    $closed = expenseRecord($owner, ['settled_at' => now()]);
    $pool = ExpenseInvoice::create(expenseData(['is_unassigned' => true]));
    $this->actingAs($owner)->delete(route('expenses.destroy', $invoice), ['revision' => 1])->assertSessionHasErrors('confirm');
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => 2])->assertStatus(409);
    $assigned = expenseRecord($owner, ['created_by' => $other->id]);
    $this->get(route('expenses.index'))->assertDontSee('action="'.route('expenses.destroy', $assigned).'" onsubmit=', false);
    $this->get(route('expenses.edit', $assigned))->assertDontSee('action="'.route('expenses.destroy', $assigned).'" onsubmit=', false);
    foreach ([$foreign, $closed, $pool, $assigned] as $forbidden) {
        $this->delete(route('expenses.destroy', $forbidden), ['confirm' => 1, 'revision' => 1])->assertForbidden();
        expect($forbidden->fresh()->deleted_at)->toBeNull();
    }
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => 1])->assertRedirect(route('expenses.index', ['tab' => 'own']));
    $this->assertSoftDeleted('expense_invoices', ['id' => $invoice->id, 'deleted_by' => $owner->id]);
    $this->get(route('expenses.index'))->assertDontSee('DELETE-OWN');
    $this->get(route('expenses.edit', $invoice))->assertNotFound();
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => 2]))->assertNotFound();
    $this->post(route('expenses.claim', $invoice), ['confirm' => 1])->assertNotFound();
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => 2])->assertNotFound();
});

test('accounting can remove shared and manually assigned open invoices without publishing them', function () {
    $finance = expenseUser(true);
    $owner = expenseUser();
    $records = [expenseRecord($owner),
        ExpenseInvoice::create(expenseData(['is_unassigned' => true])),
        ExpenseInvoice::create(expenseData(['owner_name' => 'Ręczny kupujący', 'is_unassigned' => false]))];
    $this->actingAs($finance);
    foreach ($records as $invoice) {
        $this->get(route('expenses.edit', $invoice))->assertOk()->assertSee(route('expenses.destroy', $invoice), false);
        $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => 1])->assertSessionHas('success');
        $this->assertSoftDeleted('expense_invoices', ['id' => $invoice->id, 'deleted_by' => $finance->id]);
    }
    expect(ExpenseInvoice::count())->toBe(0)->and(ExpenseInvoice::withTrashed()->count())->toBe(3);
});

test('accounting can publish a simple invoice and remove it from the pool by assigning an outside buyer', function () {
    $accountant = expenseUser(true);
    $employee = expenseUser();
    $data = [
        'simple_entry' => 1,
        'payment_choice' => 'unpaid',
        'purchase_date' => '2026-11-13',
        'gross_amount' => '123.45',
        'invoice_number' => 'SIMPLE-POOL',
    ];

    $this->actingAs($accountant)->post(route('expenses.store'), $data + ['accounting_entry' => 1])->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::sole();
    expect($invoice->is_unassigned)->toBeTrue()->and($invoice->owner_id)->toBeNull();

    $pool = route('expenses.index', ['tab' => 'pool']);
    $this->actingAs($employee)->get($pool)->assertOk()->assertSee('SIMPLE-POOL')->assertSee('Moja');

    $this->actingAs($accountant)->put(route('expenses.update', $invoice), $data + [
        'revision' => $invoice->revision,
        'owner_mode' => 'manual',
        'owner_name' => 'Osoba spoza systemu',
    ])->assertSessionHasNoErrors();

    expect($invoice->fresh()->owner_name)->toBe('Osoba spoza systemu');
    $this->actingAs($employee)->get($pool)->assertOk()->assertDontSee('SIMPLE-POOL');
    $this->get(route('expenses.edit', $invoice))->assertNotFound();
});

test('invoice purchase date cannot be in the future and saving opens my invoices', function () {
    $this->actingAs(expenseUser());
    $data = [
        'simple_entry' => 1,
        'payment_choice' => 'personal',
        'gross_amount' => '123.45',
    ];
    $this->post(route('expenses.store'), $data + ['purchase_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('purchase_date');
    $this->post(route('expenses.store'), $data + ['purchase_date' => today()->toDateString()])->assertRedirect(route('expenses.index'));
    $invoice = ExpenseInvoice::sole();
    $this->put(route('expenses.update', $invoice), $data + [
        'revision' => $invoice->revision,
        'purchase_date' => today()->addDay()->toDateString(),
    ])->assertSessionHasErrors('purchase_date');
});

test('only the owner can confirm a settled invoice from their list', function () {
    $owner = expenseUser();
    $accountant = expenseUser(true);
    $invoice = expenseRecord($owner, ['workflow_status' => 'settled', 'settled_at' => now(), 'revision' => 1]);
    $this->actingAs($accountant)->get(route('expenses.index', ['tab' => 'all']))->assertOk()->assertDontSee('Potwierdź rozliczenie');
    $this->actingAs($owner)->get(route('expenses.index'))->assertOk()->assertSee('Potwierdź rozliczenie')->assertSee('Zgłoś problem')->assertSee('aria-haspopup="dialog"', false);
    $this->post(route('expenses.workflow', $invoice), [
        'revision' => $invoice->revision,
        'action' => 'closed',
        'from_list' => 1,
    ])->assertRedirect(route('expenses.index', ['tab' => 'own']));
    expect($invoice->fresh()->workflow_status)->toBe('closed');
});

test('accounting can mark a new invoice as read from the list', function () {
    $owner = expenseUser();
    $accountant = expenseUser(true);
    $invoice = expenseRecord($owner, ['workflow_status' => 'new', 'revision' => 1, 'gross_amount' => '123.45']);
    $action = ['action' => 'read', 'revision' => 1, 'from_list' => 1, 'tab' => 'all'];
    $this->actingAs($owner)->get(route('expenses.index'))->assertOk()->assertDontSee('Oznacz jako odczytaną');
    $this->post(route('expenses.workflow', $invoice), $action)->assertForbidden();
    $this->actingAs($accountant)->get(route('expenses.index', ['tab' => 'all']))->assertOk()->assertSee('Oznacz jako odczytaną');
    $this->post(route('expenses.workflow', $invoice), $action)->assertRedirect(route('expenses.index', ['tab' => 'all']));
    expect($invoice->fresh()->workflow_status)->toBe('read');
    $this->get(route('expenses.index', ['tab' => 'all']))->assertOk()->assertSee('data-expense-operation', false)->assertSee('Zastrzeżenia')->assertDontSee('name="settlement_amount"', false);
});

test('accounting entry is explicit and an accountant who claims acts as the employee', function () {
    $finance = expenseUser(true);
    $employee = expenseUser();
    $data = [
        'simple_entry' => 1,
        'purchase_date' => today()->toDateString(),
        'gross_amount' => '123.45',
        'paid_by' => '',
    ];
    $this->actingAs($employee)->post(route('expenses.store'), $data + ['accounting_entry' => 1])->assertForbidden();
    $this->actingAs($finance)->get(route('expenses.index', ['tab' => 'all']))->assertSee('Dodaj fakturę jako księgowość');
    $this->get(route('expenses.create'))->assertOk()->assertDontSee('name="owner_mode"', false)
        ->assertDontSee('name="paid_by"', false)->assertSee('Kupujący');
    $this->post(route('expenses.store'), $data + ['payment_choice' => 'personal'])->assertRedirect(route('expenses.index'));
    $personal = ExpenseInvoice::sole();
    expect($personal->owner_id)->toBe($finance->id)->and($personal->paid_by)->toBeNull();

    $this->post(route('expenses.store'), $data + ['accounting_entry' => 1])->assertRedirect(route('expenses.index', ['tab' => 'all']));
    $pool = ExpenseInvoice::where('is_unassigned', true)->sole();
    expect($pool->payment_status)->toBe('unknown')->and($pool->paid_by)->toBeNull();
    $this->post(route('expenses.claim', $pool), ['confirm' => 1])->assertRedirect(route('expenses.edit', $pool));
    $this->get(route('expenses.edit', $pool))->assertOk()->assertDontSee('data-expense-operation', false)->assertDontSee('name="owner_mode"', false);
    expect($pool->fresh()->workflow_status)->toBe('new');

    $pool->forceFill(['workflow_status' => 'read'])->save();
    $this->post(route('expenses.workflow', $pool), [
        'action' => 'settled',
        'revision' => $pool->fresh()->revision,
        'settlement_amount' => '123.45',
        'settlement_method' => 'refund',
    ])->assertForbidden();
    $this->put(route('expenses.update', $pool), array_replace($data, [
        'revision' => $pool->fresh()->revision,
        'payment_choice' => 'personal',
        'paid_by' => 'Osoba spoza systemu',
    ]))->assertSessionHasNoErrors();
    expect($pool->fresh()->paid_by)->toBe('Osoba spoza systemu');
});

test('invoice list sorts the combined payment label and keeps old fields in details', function () {
    $owner = expenseUser();
    $personal = expenseRecord($owner, [
        'invoice_number' => 'PAY-PERSONAL',
        'payment_status' => 'paid',
        'payment_source' => 'personal',
        'wz_number' => 'WZ-HISTORY',
        'net_amount' => '12.00',
    ]);
    expenseRecord($owner, ['invoice_number' => 'PAY-UNPAID', 'payment_status' => 'unpaid']);
    $this->actingAs($owner)->get(route('expenses.index', ['table_sort' => 'payment_label', 'table_direction' => 'asc']))
        ->assertOk()->assertSeeInOrder(['PAY-UNPAID', 'PAY-PERSONAL'])->assertDontSee('WZ-HISTORY')->assertDontSee('Więcej kolumn');
    $this->get(route('expenses.index', ['table_sort' => 'payment_label', 'table_direction' => 'desc']))
        ->assertOk()->assertSeeInOrder(['PAY-PERSONAL', 'PAY-UNPAID']);
    $this->get(route('expenses.edit', $personal))->assertOk()->assertSee('Dane ze starszego formularza')->assertSee('WZ-HISTORY');
});

test('an accountant processes their own invoice as accounting and confirms it as employee', function () {
    $finance = expenseUser(true);
    $invoice = expenseRecord($finance, ['workflow_status' => 'new', 'revision' => 1, 'gross_amount' => '123.45']);
    $this->actingAs($finance)->get(route('expenses.index'))->assertOk()->assertDontSee('Oznacz jako odczytaną');
    $this->get(route('expenses.index', ['tab' => 'all']))->assertOk()->assertSee('Oznacz jako odczytaną');
    $workflow = route('expenses.workflow', $invoice);
    $this->post($workflow, ['action' => 'read', 'revision' => 1])->assertForbidden();
    $this->post($workflow, ['action' => 'read', 'revision' => 1, 'tab' => 'all', 'from_list' => 1])
        ->assertRedirect(route('expenses.index', ['tab' => 'all']));
    $this->get(route('expenses.edit', $invoice))->assertOk()->assertDontSee('Wybierz działanie');
    $this->get(route('expenses.edit', ['invoice' => $invoice, 'tab' => 'all']))->assertOk()->assertSee('Wybierz działanie');
    $this->post($workflow, ['action' => 'settled', 'revision' => 2, 'tab' => 'all', 'settlement_method' => 'refund'])
        ->assertSessionHasNoErrors();
    $this->get(route('expenses.index'))->assertOk()->assertSee('Potwierdź rozliczenie');
    $this->post($workflow, ['action' => 'closed', 'revision' => 3])->assertSessionHasNoErrors();
    expect($invoice->fresh()->workflow_status)->toBe('closed');
    $this->get(route('expenses.index'))->assertOk()->assertDontSee('Usuń fakturę '.$invoice->invoice_number);
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => $invoice->fresh()->revision])->assertForbidden();
    $this->post(route('expenses.reopen', $invoice), ['confirm' => 1, 'revision' => $invoice->fresh()->revision])->assertSessionHas('success');
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => $invoice->fresh()->revision])->assertSessionHas('success');
    $this->assertSoftDeleted('expense_invoices', ['id' => $invoice->id, 'deleted_by' => $finance->id]);
});

test('excel imports stay outside settlement while allowing editing and deletion', function () {
    $finance = expenseUser(true);
    $owner = expenseUser();
    $invoice = expenseRecord($owner, ['accounting_note' => 'Import-ID: excel-costs-v1:example', 'revision' => 1]);
    $this->actingAs($finance)->get(route('expenses.index', ['tab' => 'all']))
        ->assertOk()->assertDontSee('Wybierz działanie')->assertSee('Usuń fakturę');
    $this->get(route('expenses.edit', $invoice))->assertOk()->assertDontSee('Wybierz działanie');
    $this->post(route('expenses.workflow', $invoice), ['action' => 'settled', 'revision' => 1, 'settlement_method' => 'none'])->assertStatus(409);
    $this->post(route('expenses.settle', $invoice), ['confirm' => 1, 'revision' => 1])->assertStatus(409);
    $this->put(route('expenses.update', $invoice), expenseData(['revision' => 1, 'description' => 'Poprawiony opis']))->assertSessionHasNoErrors();
    expect($invoice->fresh()->description)->toBe('Poprawiony opis');
    $this->delete(route('expenses.destroy', $invoice), ['confirm' => 1, 'revision' => 2])->assertSessionHas('success');
});

test('administrators cannot delete closed invoices even within their register access', function () {
    $admin = expenseUser();
    $admin->assignRole(Role::findOrCreate('admin'));
    $closed = expenseRecord($admin, ['settled_at' => now(), 'workflow_status' => 'closed', 'revision' => 1]);
    $private = expenseRecord(expenseUser(), ['settled_at' => now(), 'workflow_status' => 'closed', 'revision' => 1]);

    $this->actingAs($admin)->get(route('expenses.index'))->assertOk()->assertDontSee('Usuń fakturę '.$closed->invoice_number);
    $this->delete(route('expenses.destroy', $private), ['confirm' => 1, 'revision' => $private->revision])->assertForbidden();
    $this->delete(route('expenses.destroy', $closed), ['confirm' => 1, 'revision' => $closed->revision])->assertForbidden();
    expect($closed->fresh()->deleted_at)->toBeNull();
});

test('amount date and project filters combine before pagination and preserve invoice privacy', function () {
    $owner = expenseUser();
    $other = expenseUser();
    $company = Company::create(['name' => 'Filtry']);
    $project = Project::create(['company_id' => $company->id, 'number' => 'FILTER', 'name' => 'Projekt filtrów', 'status' => 'active']);
    expenseRecord($owner, ['invoice_number' => 'MATCH-EXACT', 'gross_amount' => 123.45, 'purchase_date' => '2026-11-02', 'project_id' => $project->id]);
    expenseRecord($owner, ['invoice_number' => 'MATCH-RANGE', 'gross_amount' => 150, 'purchase_date' => '2026-11-03', 'project_id' => $project->id]);
    expenseRecord($other, ['invoice_number' => 'PRIVATE-FILTER', 'gross_amount' => 123.45, 'purchase_date' => '2026-11-02', 'project_id' => $project->id]);
    $url = route('expenses.index');
    $this->actingAs($owner)->get($url.'?amount_from=123.45&date_from=2026-11-02&project_id='.$project->id)
        ->assertOk()->assertSee('MATCH-EXACT')->assertDontSee('MATCH-RANGE')->assertDontSee('PRIVATE-FILTER');
    $this->get($url.'?amount_to=150&date_to=2026-11-03')->assertOk()->assertSee('MATCH-RANGE')->assertDontSee('MATCH-EXACT');
    $this->withHeader('X-Expense-Results', '1')->get($url.'?amount_from=123.45&amount_to=150&date_from=2026-11-02&date_to=2026-11-03&table_sort=gross_amount&table_direction=asc')
        ->assertOk()->assertSeeInOrder(['MATCH-EXACT', 'MATCH-RANGE'])->assertDontSee('PRIVATE-FILTER');
    $this->get($url.'?amount_from=200&amount_to=100')->assertSessionHasErrors('amount_to');
});

test('accounting reopens confirmed settlements while preserving history and blocking stale actions', function () {
    $owner = expenseUser();
    $finance = expenseUser(true);
    foreach (['settled', 'closed'] as $status) {
        $invoice = expenseRecord($owner, ['workflow_status' => $status, 'settled_at' => now(), 'settled_by' => $finance->id, 'settlement_amount' => 100, 'settlement_method' => 'refund']);
        $invoice->recordWorkflow($status, $owner);
        $invoice->save();
        $payload = ['revision' => 1, 'confirm' => 1];
        $this->actingAs($owner)->post(route('expenses.reopen', $invoice), $payload)->assertForbidden();
        $this->actingAs($finance)->delete(route('expenses.destroy', $invoice), $payload)->assertForbidden();
        $this->get(route('expenses.edit', ['invoice' => $invoice, 'tab' => 'all']))->assertOk()
            ->assertSee('Edytuj — cofnij rozliczenie')->assertSee('Data i godzina')->assertSee('Czynność');
        $this->post(route('expenses.reopen', $invoice), ['revision' => 2, 'confirm' => 1])->assertStatus(409);
        $this->post(route('expenses.reopen', $invoice), $payload)->assertRedirect(route('expenses.edit', ['invoice' => $invoice, 'tab' => 'all']));
        $invoice->refresh();
        expect($invoice->workflow_status)->toBe('new')->and($invoice->settled_at)->toBeNull()
            ->and($invoice->settled_by)->toBeNull()->and($invoice->settlement_method)->toBeNull()->and($invoice->settlement_amount)->toBeNull()
            ->and($invoice->revision)->toBe(2)->and($invoice->workflow_history)->toHaveCount(2)
            ->and($invoice->workflow_history[1]['actor_id'])->toBe($finance->id);
        $this->post(route('expenses.reopen', $invoice), $payload)->assertStatus(409);
        $this->actingAs($owner)->post(route('expenses.workflow', $invoice), ['action' => 'closed', 'revision' => 2])->assertStatus(409);
        $this->actingAs($finance)->put(route('expenses.update', $invoice), expenseData(['revision' => 2, 'cost_center' => 'Poprawiony koszt']))->assertSessionHasNoErrors();
        expect($invoice->fresh()->cost_center)->toBe('Poprawiony koszt');
    }
});

test('invoice attachments support creation later uploads and scoped downloads', function () {
    Storage::fake('local');
    $owner = expenseUser();
    $other = expenseUser();
    $finance = expenseUser(true);
    $this->actingAs($owner)->post(route('expenses.store'), expenseData([
        'attachments' => [UploadedFile::fake()->image('faktura.jpg'), UploadedFile::fake()->create('faktura.pdf', 5, 'application/pdf')],
    ]))->assertSessionHasNoErrors();
    $invoice = ExpenseInvoice::sole();
    expect($invoice->attachments)->toHaveCount(2);
    foreach ($invoice->attachments as $file) {
        Storage::disk('local')->assertExists($file->path);
        expect($file->path)->toStartWith('documents/expense-invoices/'.$invoice->id.'/');
        $url = route('expenses.attachments.show', [$invoice, $file->id]);
        $this->get($url)->assertOk()->assertDownload($file->name);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->post(route('expenses.attachments.store', $invoice), ['attachments' => [UploadedFile::fake()->image('foreign.jpg')]])->assertForbidden();
        $this->actingAs($finance)->get($url)->assertOk();
        $this->actingAs($owner);
    }
    $invoice->update(['settled_at' => now(), 'workflow_status' => 'closed']);
    $this->post(route('expenses.attachments.store', $invoice), ['attachments' => [UploadedFile::fake()->image('dodatkowe.png')]])->assertSessionHasNoErrors();
    expect($invoice->fresh()->attachments)->toHaveCount(3);
    $this->get(route('expenses.edit', $invoice))->assertOk()->assertSee('faktura.pdf')->assertSee('Wstecz');
    $foreign = expenseRecord($owner);
    $this->get(route('expenses.attachments.show', [$foreign, $invoice->attachments->first()->id]))->assertNotFound();
});

test('invalid attachments do not create an invoice or files and pooled files stay private', function () {
    Storage::fake('local');
    $owner = expenseUser();
    $this->actingAs($owner)->post(route('expenses.store'), expenseData([
        'attachments' => [UploadedFile::fake()->create('script.html', 3, 'text/html')],
    ]))->assertSessionHasErrors('attachments.0');
    expect(ExpenseInvoice::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
    $invoice = expenseRecord($owner, ['owner_id' => null, 'is_unassigned' => true]);
    $this->post(route('expenses.attachments.store', $invoice), ['attachments' => [UploadedFile::fake()->image('pool.jpg')]])->assertForbidden();
});
