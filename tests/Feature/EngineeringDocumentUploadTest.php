<?php

use App\Models\Audit;
use App\Models\AuditType;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\IsoSectionDocument;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

test('engineering attachments use the same validation in every document upload entry point', function (string $area) {
    Storage::fake('local');
    CompanySettings::create(['name' => 'CAD QA', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm']]);
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($user);
    $company = Company::create(['name' => 'Firma CAD', 'company_type' => 'client', 'status' => 'active']);
    $type = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'AUD/CAD', 'title' => 'CAD', 'manager_id' => $user->id, 'status' => 'draft']);
    $audit->surveys()->create(['audit_type_id' => $type->id, 'title' => $type->name, 'status' => 'draft']);
    $project = Project::create(['company_id' => $company->id, 'number' => 'PR/CAD', 'name' => 'CAD', 'manager_id' => $user->id, 'status' => 'active']);
    $folder = $project->documentFolders()->create(['name' => 'Modele', 'created_by' => $user->id]);
    $share = $folder->shares()->create(['access_level' => 'upload', 'active' => true, 'created_by' => $user->id]);
    $url = match ($area) {
        'company' => route('documents.store'),
        'project' => route('projects.documents.store', $project),
        'audit' => route('audits.documents.store', $audit),
        'public' => URL::signedRoute('public.project-documents.upload', $share),
        'iso-client' => route('audits.iso-documents.store', $audit),
        'iso-template' => route('audit-types.iso-documents.store', $type),
    };
    $data = ['company_id' => $company->id, 'section_id' => 'intro', 'version_number' => '1.0'];
    $upload = fn (string $name, string $bytes) => $area === 'company'
        ? ['file' => UploadedFile::fake()->createWithContent($name, $bytes)]
        : ['files' => [UploadedFile::fake()->createWithContent($name, $bytes)]];
    $this->post($url, $data + $upload('Instalacja.nwd', 'Navisworks model data'))->assertRedirect()->assertSessionHasNoErrors();
    $model = str_starts_with($area, 'iso-') ? IsoSectionDocument::class : Document::class;
    $document = $model::where('original_filename', 'Instalacja.nwd')->firstOrFail();
    expect(Storage::disk('local')->get($document->stored_path))->toBe('Navisworks model data');
    expect($document->mime_type)->not->toBe('application/x-msdownload');
    $before = Storage::disk('local')->allFiles();
    $this->post($url, $data + $upload('Podejrzany.dwg', "MZ\x00executable"))->assertSessionHasErrors($area === 'company' ? 'file' : 'files.0');
    expect(Storage::disk('local')->allFiles())->toBe($before);
    expect($model::where('original_filename', 'Podejrzany.dwg')->exists())->toBeFalse();
})->with(['company', 'project', 'audit', 'public', 'iso-client', 'iso-template']);
