<?php

use App\Models\Audit;
use App\Models\AuditDocumentFolder;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    CompanySettings::create(['name' => 'Drzewo dokumentów', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm', 'dashboard']]);
    $this->manager = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Firma dokumentów', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['company_id' => $this->company->id, 'number' => 'PR-TREE', 'name' => 'Projekt dokumentów', 'manager_id' => $this->manager->id, 'status' => 'active', 'created_by' => $this->manager->id]);
    $this->folder = $this->project->documentFolders()->create(['name' => 'Dokumentacja techniczna', 'created_by' => $this->manager->id]);
    $this->file = Document::create(['company_id' => $this->company->id, 'project_id' => $this->project->id, 'project_document_folder_id' => $this->folder->id, 'original_filename' => 'instrukcja.pdf', 'stored_path' => 'documents/instrukcja.pdf', 'size' => 100, 'type' => 'upload', 'uploaded_by' => $this->manager->id]);
});

function documentTreeDom(string $html): DOMXPath
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);

    return new DOMXPath($dom);
}

test('project folders are collapsed branches and all link options are inside sharing disclosure', function () {
    $share = $this->folder->shares()->create(['access_level' => 'view', 'active' => true, 'expires_at' => now()->addDay(), 'created_by' => $this->manager->id]);
    $html = $this->actingAs($this->manager)->get(route('projects.show', [$this->project, 'tab' => 'documents']))->assertOk()->getContent();
    $dom = documentTreeDom($html);
    expect($dom->query('//details[@data-document-folder="folder-'.$this->folder->id.'" and not(@open)]')->length)->toBe(1)
        ->and($dom->query('//details[@data-document-sharing and not(@open)]/summary')->item(0)->textContent)->toContain('Udostępnienie')
        ->and($dom->query('//details[@data-document-sharing]//input[@name="expires_at"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="expires_at" and not(ancestor::details[@data-document-sharing])]')->length)->toBe(0)
        ->and($dom->query('//details[@data-document-sharing]//input[contains(@id,"share-url")]')->length)->toBe(1);
    $this->patch(route('projects.document-folders.shares.revoke', [$this->project, $this->folder, $share]))->assertSessionHas('success');
    expect($share->fresh()->active)->toBeFalse();
});

test('readers retain folder browsing but never receive sharing controls or signed links', function () {
    $share = $this->folder->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id]);
    $role = Role::findOrCreate('tree_reader');
    foreach (['projects.view', 'projects.documents.view'] as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name));
    }
    $reader = User::factory()->create()->assignRole($role);
    $this->project->members()->attach($reader);
    $html = $this->actingAs($reader)->get(route('projects.show', [$this->project, 'tab' => 'documents']))->assertOk()
        ->assertSee('instrukcja.pdf')->assertDontSee(URL::signedRoute('public.project-documents.show', $share), false)->getContent();
    expect(documentTreeDom($html)->query('//details[@data-document-sharing]')->length)->toBe(0);
    $this->post(route('projects.document-folders.shares.store', [$this->project, $this->folder]), ['access_level' => 'upload'])->assertForbidden();
});

test('global and company document trees retain project folder hierarchy and access scopes', function () {
    $private = Project::create(['company_id' => $this->company->id, 'number' => 'PR-PRIVATE', 'name' => 'Tajny projekt', 'manager_id' => $this->manager->id, 'status' => 'active']);
    $folder = $private->documentFolders()->create(['name' => 'Tajny katalog']);
    Document::create(['company_id' => $this->company->id, 'project_id' => $private->id, 'project_document_folder_id' => $folder->id, 'original_filename' => 'tajny.pdf', 'stored_path' => 'documents/tajny.pdf', 'size' => 100, 'type' => 'upload']);
    $role = Role::findOrCreate('document_tree_reader');
    foreach (['projects.view', 'projects.documents.view', 'documents.view', 'crm.view'] as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name));
    }
    $reader = User::factory()->create()->assignRole($role);
    $this->project->members()->attach($reader);
    foreach ([route('documents.index'), route('companies.show', $this->company)] as $url) {
        $this->actingAs($reader)->get($url)->assertOk()->assertSee('Projekt dokumentów')->assertSee('Dokumentacja techniczna')->assertSee('instrukcja.pdf')->assertDontSee('Tajny katalog')->assertDontSee('Tajny projekt')->assertDontSee('tajny.pdf');
    }
    $html = $this->get(route('documents.index', ['q' => 'instrukcja', 'table_sort' => 'size', 'table_direction' => 'desc']))->assertOk()->getContent();
    $dom = documentTreeDom($html);
    expect($dom->query('//details[@data-document-folder and not(@open)]')->length)->toBe(0)
        ->and($dom->query('//table[@data-server-sort]//td[@data-sort-value="100"]')->length)->toBe(1);
});

test('audit documents use the same accessible collapsed folder tree', function () {
    $audit = Audit::create(['company_id' => $this->company->id, 'number' => 'AU-TREE', 'title' => 'Audyt dokumentów', 'status' => 'draft', 'manager_id' => $this->manager->id]);
    $folder = AuditDocumentFolder::create(['audit_id' => $audit->id, 'name' => 'Dane pomiarowe', 'created_by' => $this->manager->id]);
    Document::create(['company_id' => $this->company->id, 'audit_id' => $audit->id, 'audit_document_folder_id' => $folder->id, 'original_filename' => 'pomiar.pdf', 'stored_path' => 'documents/pomiar.pdf', 'size' => 200, 'type' => 'upload']);
    $html = $this->actingAs($this->manager)->get(route('audits.show', [$audit, 'tab' => 'documents']))->assertOk()->assertSee('pomiar.pdf')->getContent();
    expect(documentTreeDom($html)->query('//details[@data-document-folder="folder-'.$folder->id.'" and not(@open)]')->length)->toBe(1);
});
