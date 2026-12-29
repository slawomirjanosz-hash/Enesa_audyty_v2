<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Offer;
use App\Models\Project;
use App\Models\User;
use App\Services\DocumentArchive;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    CompanySettings::create(['name' => 'Firma', 'enabled_modules' => ['documents', 'projects', 'audits', 'crm', 'offers']]);
    $this->actor = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Klient', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['company_id' => $this->company->id, 'number' => 'ZIP-P', 'name' => 'Projekt', 'manager_id' => $this->actor->id, 'status' => 'active']);
    $this->audit = Audit::create(['company_id' => $this->company->id, 'number' => 'ZIP-A', 'title' => 'Audyt', 'manager_id' => $this->actor->id, 'status' => 'draft']);
    $this->actingAs($this->actor);
});

function archiveTestDocument($test, string $filename, string $content, array $attributes = []): Document
{
    $path = 'zip/'.Str::uuid();
    Storage::disk('local')->put($path, $content);

    return Document::create($attributes + ['company_id' => $test->company->id, 'original_filename' => $filename,
        'stored_path' => $path, 'size' => strlen($content), 'type' => 'upload', 'uploaded_by' => $test->actor->id]);
}

test('selected company project and audit files are returned intact with safe distinct ZIP filenames', function () {
    $one = archiveTestDocument($this, 'Rysunek.dwg', 'CAD-project', ['project_id' => $this->project->id]);
    $two = archiveTestDocument($this, 'rysunek.dwg', 'CAD-audit', ['audit_id' => $this->audit->id]);
    $three = archiveTestDocument($this, '../załącznik.pdf', '%PDF-original');
    $response = $this->get(route('documents.download-selected', ['document_ids' => [$one->id, $two->id, $three->id]]))
        ->assertOk()->assertHeader('Content-Type', 'application/zip');
    $path = $response->baseResponse->getFile()->getPathname();
    try {
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue()
            ->and($zip->numFiles)->toBe(3)
            ->and($zip->getFromName('Rysunek.dwg'))->toBe('CAD-project')
            ->and($zip->getFromName('rysunek (2).dwg'))->toBe('CAD-audit')
            ->and($zip->getFromName('załącznik.pdf'))->toBe('%PDF-original');
        $zip->close();
        // Symfony removes the temporary ZIP after the response is sent.
        ob_start();
        $response->baseResponse->sendContent();
        ob_end_clean();
        expect(file_exists($path))->toBeFalse();
        Storage::disk('local')->assertExists([$one->stored_path, $two->stored_path, $three->stored_path]);
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
    }
});

test('one unauthorized document rejects the entire selection even for a missing physical file', function () {
    $reader = User::factory()->create()->assignRole(Role::findOrCreate('zip_reader'));
    foreach (['projects.view', 'projects.documents.view'] as $name) {
        $reader->givePermissionTo(Permission::findOrCreate($name));
    }
    $this->project->members()->attach($reader);
    $allowed = archiveTestDocument($this, 'moj.txt', 'allowed', ['project_id' => $this->project->id]);
    $other = Project::create(['number' => 'ZIP-OTHER', 'name' => 'Inny projekt', 'manager_id' => $this->actor->id]);
    $denied = archiveTestDocument($this, 'obcy.txt', 'denied', ['project_id' => $other->id]);
    Storage::disk('local')->delete($denied->stored_path);
    $this->actingAs($reader)->get(route('documents.download-selected', ['document_ids' => [$allowed->id, $denied->id]]))->assertForbidden();
    CompanySettings::first()->update(['enabled_modules' => ['projects']]);
    $response = $this->get(route('documents.download-selected', ['document_ids' => [$allowed->id]]))->assertOk();
    unlink($response->baseResponse->getFile()->getPathname());
});

test('explicit document sharing and full read only access allow downloading without edit rights', function (bool $readOnly) {
    $reader = User::factory()->create()->assignRole(Role::findOrCreate('zip_shared_reader'));
    if ($readOnly) {
        $reader->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    } else {
        $reader->givePermissionTo(Permission::findOrCreate('projects.view'));
        $this->project->members()->attach($reader);
    }
    $file = archiveTestDocument($this, 'udostepniony.txt', 'shared', ['project_id' => $this->project->id]);
    $file->userGrants()->create(['user_id' => $reader->id, 'granted_by' => $this->actor->id]);
    $response = $this->actingAs($reader)->get(route('documents.download-selected', ['document_ids' => [$file->id]]))->assertOk();
    unlink($response->baseResponse->getFile()->getPathname());
})->with([false, true]);

test('bulk ZIP does not bypass offer price restrictions', function () {
    $reader = User::factory()->create()->assignRole(Role::findOrCreate('zip_offer_reader'));
    foreach (['documents.view', 'offers.view'] as $permission) {
        $reader->givePermissionTo(Permission::findOrCreate($permission));
    }
    $offer = Offer::create(['company_id' => $this->company->id, 'offer_number' => 'ZIP-OFFER', 'assigned_user_id' => $reader->id]);
    $file = archiveTestDocument($this, 'oferta.pdf', '%PDF-price', ['offer_id' => $offer->id, 'type' => 'offer_pdf']);
    expect($reader->can('view', $file))->toBeTrue()->and($reader->can('viewPrices', $offer))->toBeFalse();
    $this->actingAs($reader)->get(route('documents.download-selected', ['document_ids' => [$file->id]]))->assertForbidden();
});

test('empty duplicate oversized and unknown selections fail without downloading partial archives', function () {
    $file = archiveTestDocument($this, 'plik.txt', 'test');
    foreach ([[], [$file->id, $file->id], ['not-an-id'], range(1, DocumentArchive::MAX_FILES + 1)] as $ids) {
        $this->getJson(route('documents.download-selected', ['document_ids' => $ids]))->assertUnprocessable();
    }
    $this->get(route('documents.download-selected', ['document_ids' => [$file->id, 999999]]))->assertNotFound();
    Storage::disk('local')->delete($file->stored_path);
    $this->get(route('documents.download-selected', ['document_ids' => [$file->id]]))->assertNotFound();
});

test('actual file size limits apply before building the ZIP', function () {
    $file = archiveTestDocument($this, 'duzy.dwg', 'small-metadata');
    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('exists')->with($file->stored_path)->andReturnTrue();
    $disk->shouldReceive('size')->with($file->stored_path)->andReturn(DocumentArchive::MAX_BYTES + 1);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);
    $this->get(route('documents.download-selected', ['document_ids' => [$file->id]]))->assertStatus(413);
});

test('checkbox column does not shift global server sorting and all workspace tables expose bulk controls', function () {
    $file = archiveTestDocument($this, 'plan.pdf', 'test', ['project_id' => $this->project->id]);
    foreach (['documents.index' => [], 'companies.show' => [$this->company], 'projects.show' => [$this->project, 'tab' => 'documents'], 'audits.show' => [$this->audit, 'tab' => 'documents']] as $name => $parameters) {
        $this->get(route($name, $parameters))->assertOk()->assertSee('Pobierz zaznaczone')->assertSee('data-document-bulk-form', false);
    }
    $html = $this->get(route('documents.index', ['table_sort' => 'name', 'table_direction' => 'desc']))->assertOk()->getContent();
    expect($html)->toContain('data-server-sort=",name,type,size,date,uploader"', 'data-document-select value="'.$file->id.'"');
    $client = User::factory()->create()->assignRole(Role::findOrCreate('client_user'));
    $this->actingAs($client)->get(route('documents.download-selected', ['document_ids' => [$file->id]]))->assertForbidden();
});
