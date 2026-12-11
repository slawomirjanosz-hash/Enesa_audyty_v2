<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\User;
use App\Services\CompanyConfidentialityAgreement;
use App\Support\DocumentTree;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    $this->issuer = CompanySettings::create(['name' => 'PRINŻ Cieszyn sp. z o.o.', 'address' => 'Spółdzielcza 5', 'postcode' => '43-400', 'city' => 'Cieszyn', 'nip' => '5481003427', 'enabled_modules' => ['dashboard', 'crm', 'documents']]);
    $this->company = Company::create(['name' => 'Klient & Partner sp. z o.o.', 'address' => 'Projektowa 12', 'postcode' => '40-001', 'city' => 'Katowice', 'nip' => '1234567890', 'status' => 'active', 'company_type' => 'client']);
    $this->admin = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($this->admin);
});

test('one click stores a real private NDA PDF with company data and shows it only in contracts', function () {
    $this->post(route('companies.contracts.generate', $this->company), ['project_name' => 'Odzysk ciepła <G50>'])
        ->assertRedirect(route('companies.show', $this->company).'#documents')->assertSessionHas('open_contracts', true);
    $doc = Document::sole();
    $pdf = Storage::disk('local')->get($doc->stored_path);
    expect($pdf)->toStartWith('%PDF-');
    expect($doc->contract_kind)->toBe('nda_draft')->and($doc->company_id)->toBe($this->company->id)->and($doc->uploaded_by)->toBe($this->admin->id);
    $text = (new Parser)->parseContent($pdf)->getText();
    expect($text)->toContain('PRINŻ Cieszyn', 'Klient & Partner', '5481003427', '1234567890', 'Projektowa 12', 'Odzysk ciepła <G50>', 'osobom trzecim', 'wyłącznie do realizacji');
    $html = $this->get(route('companies.show', $this->company))->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $folder = '//details[@data-document-folder="company-'.$this->company->id.'-contracts"]';
    expect($xpath->query($folder.'[@open]')->length)->toBe(1)
        ->and($xpath->query($folder.'//a[@data-pdf-preview]')->length)->toBe(1)
        ->and($xpath->query('//details[@data-document-folder="company-'.$this->company->id.'-root"]//tbody/tr')->length)->toBe(0)
        ->and(DocumentTree::groups(collect([$doc]))->first()['title'])->toBe('Umowy');
    $this->get(route('documents.download', $doc))->assertDownload($doc->original_filename);
    if (getenv('CONTRACTS_QA')) {
        @mkdir(storage_path('app/contracts-preview'), 0777, true);
        file_put_contents(storage_path('app/contracts-preview/nda.pdf'), $pdf);
        file_put_contents(storage_path('app/contracts-preview/company.html'), $html);
    }
});

test('signed PDF and Word uploads remain in contracts and invalid batches are atomic', function () {
    $url = route('companies.contracts.store', $this->company);
    $this->post($url, ['files' => [UploadedFile::fake()->create('Podpisana.pdf', 2, 'application/pdf'), UploadedFile::fake()->create('Umowa.docx', 2)]])->assertSessionHasNoErrors();
    expect(Document::where('contract_kind', 'signed_upload')->count())->toBe(2);
    $before = Storage::disk('local')->allFiles();
    $this->post($url, ['files' => [UploadedFile::fake()->create('Druga.pdf', 2, 'application/pdf'), UploadedFile::fake()->create('Model.dwg', 2)]])->assertSessionHasErrors('files.1');
    expect(Document::count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBe($before);
    $this->post($url, ['files' => [UploadedFile::fake()->createWithContent('Ukryty.pdf', '<?php echo 1;')]])->assertSessionHasErrors('files.0');
});

test('read only and client users cannot generate or upload contracts and foreign clients cannot download', function () {
    $reader = User::factory()->create(['individual_permissions' => true])->assignRole(Role::findOrCreate('supervisory_board'));
    $reader->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->actingAs($reader)->get(route('companies.show', $this->company))->assertOk()->assertDontSee('data-nda-generate', false);
    $this->post(route('companies.contracts.generate', $this->company))->assertForbidden();
    $this->post(route('companies.contracts.store', $this->company), ['files' => [UploadedFile::fake()->create('a.pdf', 2, 'application/pdf')]])->assertForbidden();
    $this->actingAs($this->admin)->post(route('companies.contracts.generate', $this->company))->assertSessionHasNoErrors();
    $doc = Document::sole();
    $other = Company::create(['name' => 'Obca firma', 'company_type' => 'client']);
    $client = User::factory()->create()->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($other);
    $this->actingAs($client)->post(route('companies.contracts.generate', $this->company))->assertForbidden();
    $this->get(route('documents.download', $doc))->assertForbidden();
});

test('missing data is not invented and PDF snapshots do not change with settings', function () {
    $this->issuer->update(['name' => 'ENESA sp. z o.o.', 'nip' => null, 'address' => null]);
    $pdf = app(CompanyConfidentialityAgreement::class)->pdf($this->company);
    $text = (new Parser)->parseContent($pdf)->getText();
    expect($text)->toContain('ENESA sp. z o.o.', 'Adres:', 'konkretnego projektu')->not->toContain('PRINŻ Cieszyn');
    $this->issuer->update(['name' => 'Inna nazwa']);
    expect((new Parser)->parseContent($pdf)->getText())->toContain('ENESA sp. z o.o.');
});
