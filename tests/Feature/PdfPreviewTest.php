<?php

use App\Models\Company;
use App\Models\CompanyReliabilityFile;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\IsoSectionDocument;
use App\Models\Project;
use App\Models\User;
use Spatie\Permission\Models\Role;

test('PDF recognition uses MIME and filename metadata without treating office files as PDF', function (string $model, array $attributes, bool $expected) {
    expect((new $model($attributes))->isPdf())->toBe($expected);
})->with([
    [Document::class, ['mime_type' => 'application/pdf', 'original_filename' => 'dokument'], true],
    [Document::class, ['original_filename' => 'dokument.PDF'], true],
    [Document::class, ['original_filename' => 'dokument.docx'], false],
    [IsoSectionDocument::class, ['original_filename' => 'dokument.pdf'], true],
    [IsoSectionDocument::class, ['mime_type' => 'application/vnd.ms-excel', 'original_filename' => 'dane.xls'], false],
    [CompanyReliabilityFile::class, ['name' => 'sprawozdanie.PDF', 'stored_path' => 'uuid'], true],
]);

test('document PDF names open the shared viewer while explicit downloads and office links stay direct', function () {
    CompanySettings::create(['name' => 'PDF', 'enabled_modules' => ['projects', 'documents', 'crm', 'dashboard']]);
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $company = Company::create(['name' => 'Firma PDF', 'company_type' => 'client', 'status' => 'active']);
    $project = Project::create(['company_id' => $company->id, 'number' => 'PDF-TEST', 'name' => 'Projekt PDF', 'manager_id' => $user->id, 'status' => 'active']);
    $pdf = Document::create(['company_id' => $company->id, 'project_id' => $project->id, 'original_filename' => 'raport.pdf', 'stored_path' => 'raport.pdf', 'type' => 'upload', 'size' => 100]);
    $word = Document::create(['company_id' => $company->id, 'project_id' => $project->id, 'original_filename' => 'raport.docx', 'stored_path' => 'raport.docx', 'type' => 'upload', 'size' => 100]);
    foreach ([route('projects.show', [$project, 'tab' => 'documents']), route('documents.index'), route('companies.show', $company)] as $url) {
        $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new DOMXPath($dom);
        expect($xpath->query('//*[@id="pdf-modal"]')->length)->toBe(1)
            ->and($xpath->query('//a[@data-pdf-preview and contains(@href,"/'.$pdf->id.'")]')->length)->toBeGreaterThan(0)
            ->and($xpath->query('//a[@data-pdf-preview and contains(@href,"/'.$word->id.'")]')->length)->toBe(0);
        $download = $xpath->query('//a[@title="Pobierz" and contains(@href,"/'.$pdf->id.'") and not(@data-pdf-preview)]');
        if (! str_contains($url, '/projects/')) {
            expect($download->length)->toBe(1);
        }
    }
});
