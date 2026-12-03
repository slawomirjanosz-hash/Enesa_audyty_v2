<?php

use App\Models\Audit;
use App\Models\AuditDocumentFolder;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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
    expect(documentTreeDom($html)->query('//*[@data-document-upload or @data-document-create-open]')->length)->toBe(0);
    $this->post(route('projects.document-folders.shares.store', [$this->project, $this->folder]), ['access_level' => 'upload'])->assertForbidden();
    $this->post(route('projects.document-folders.store', $this->project), ['name' => 'Niedozwolony katalog'])->assertForbidden();
    $this->post(route('projects.documents.store', $this->project), ['project_document_folder_id' => $this->folder->id, 'files' => [UploadedFile::fake()->create('niedozwolony.pdf', 2, 'application/pdf')]])->assertForbidden();
});

test('new directories open after creation and uploads are bound to their own workspace folder', function (string $kind) {
    $workspace = $kind === 'projects' ? $this->project : Audit::create(['company_id' => $this->company->id, 'number' => 'AU-UPLOAD', 'title' => 'Audyt plików', 'status' => 'draft', 'manager_id' => $this->manager->id]);
    $this->actingAs($this->manager)->post(route($kind.'.document-folders.store', $workspace), ['name' => ' Nowa dokumentacja '])
        ->assertRedirect(route($kind.'.show', [$workspace, 'tab' => 'documents']))->assertSessionHas('document_folder');
    $folder = $workspace->documentFolders()->where('name', 'Nowa dokumentacja')->firstOrFail();
    $folderField = $kind === 'projects' ? 'project_document_folder_id' : 'audit_document_folder_id';
    $html = $this->get(route($kind.'.show', [$workspace, 'tab' => 'documents']))->assertOk()->getContent();
    $dom = documentTreeDom($html);
    $branch = '//details[@data-document-folder="folder-'.$folder->id.'"]';
    expect($dom->query($branch.'[@open]')->length)->toBe(1)
        ->and($dom->query($branch.'//form[@data-document-upload]//input[@name="'.$folderField.'" and @type="hidden" and @value="'.$folder->id.'"]')->length)->toBe(1)
        ->and($dom->query('//div[@data-document-tree]//form[@enctype="multipart/form-data"]//select')->length)->toBe(0);
    $this->post(route($kind.'.documents.store', $workspace), [$folderField => $folder->id, 'files' => [UploadedFile::fake()->create('nowy.pdf', 2, 'application/pdf')]])->assertSessionHas('success');
    $document = Document::where($folderField, $folder->id)->where('original_filename', 'nowy.pdf')->firstOrFail();
    Storage::disk('local')->assertExists($document->stored_path);
    expect($document->company_id)->toBe($this->company->id);
    $this->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Nowa dokumentacja'])->assertSessionHasErrors('name');
    expect($workspace->documentFolders()->where('name', 'Nowa dokumentacja')->count())->toBe(1);
    $other = $kind === 'projects'
        ? Project::create(['company_id' => $this->company->id, 'number' => 'PR-OTHER', 'name' => 'Inny projekt', 'manager_id' => $this->manager->id, 'status' => 'active'])
        : Audit::create(['company_id' => $this->company->id, 'number' => 'AU-OTHER', 'title' => 'Inny audyt', 'manager_id' => $this->manager->id, 'status' => 'draft']);
    $foreignFolder = $other->documentFolders()->create(['name' => 'Obcy katalog']);
    $this->post(route($kind.'.documents.store', $workspace), [$folderField => $foreignFolder->id, 'files' => [UploadedFile::fake()->create('obcy.pdf', 2, 'application/pdf')]])->assertNotFound();
    expect(Document::where('original_filename', 'obcy.pdf')->exists())->toBeFalse();
})->with(['projects', 'audits']);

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

test('folders can contain folders with scoped sibling names, uploads and safe deletion', function (string $kind) {
    $workspace = $kind === 'projects' ? $this->project : Audit::create(['company_id' => $this->company->id, 'number' => 'AU-NEST', 'title' => 'Audyt katalogów', 'status' => 'draft', 'manager_id' => $this->manager->id]);
    $parent = $workspace->documentFolders()->create(['name' => 'Archiwum']);
    $otherParent = $workspace->documentFolders()->create(['name' => 'Ukryty sąsiad']);
    $this->actingAs($this->manager)->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Dokumenty', 'parent_id' => $parent->id])->assertSessionHas('success');
    $child = $workspace->documentFolders()->where('parent_id', $parent->id)->firstOrFail();
    $this->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Dokumenty', 'parent_id' => $otherParent->id])->assertSessionHas('success');
    $this->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Dokumenty', 'parent_id' => $parent->id])->assertSessionHasErrors('name');
    $this->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Rok 2026', 'parent_id' => $child->id])->assertSessionHas('success');
    $leaf = $workspace->documentFolders()->where('parent_id', $child->id)->firstOrFail();
    $html = $this->get(route($kind.'.show', [$workspace, 'tab' => 'documents']))->assertOk()->assertSee('Folder główny')->assertDontSee('Dokumenty bez katalogu')->getContent();
    $dom = documentTreeDom($html);
    expect($dom->query('//details[@data-document-folder="folder-'.$parent->id.'" and @open]//details[@data-document-folder="folder-'.$child->id.'" and @open]//details[@data-document-folder="folder-'.$leaf->id.'" and @open]')->length)->toBe(1)
        ->and($dom->query('//details[@data-document-folder="folder-'.$parent->id.'"]//form//input[@name="parent_id" and @value="'.$parent->id.'"]')->length)->toBe(1)
        ->and($dom->query('//details[@data-document-folder="folder-'.$parent->id.'"]/div//button[@aria-label="Usuń katalog: Archiwum" and @disabled]//i[contains(@class,"ti-trash")]')->length)->toBe(1);
    $folderField = $kind === 'projects' ? 'project_document_folder_id' : 'audit_document_folder_id';
    $this->post(route($kind.'.documents.store', $workspace), [$folderField => $leaf->id, 'files' => [UploadedFile::fake()->create('nested.pdf', 2, 'application/pdf')]])->assertSessionHas('success');
    expect(Document::where($folderField, $leaf->id)->where('original_filename', 'nested.pdf')->exists())->toBeTrue();
    foreach ([route('documents.index'), route('companies.show', $this->company)] as $url) {
        $html = $this->get($url)->assertOk()->assertSee('nested.pdf')->assertDontSee('Ukryty sąsiad')->getContent();
        expect(documentTreeDom($html)->query('//details[summary/strong[text()="Archiwum"]]//details[summary/strong[text()="Dokumenty"]]//details[summary/strong[text()="Rok 2026"]]//a[@data-pdf-preview]')->length)->toBe(1);
    }
    $response = $this->delete(route($kind.'.document-folders.destroy', [$workspace, $parent]));
    $kind === 'projects' ? $response->assertSessionHas('error') : $response->assertStatus(422);
    expect($parent->fresh())->not->toBeNull()->and($child->fresh())->not->toBeNull();
    $other = $kind === 'projects'
        ? Project::create(['number' => 'PR-NEST-OTHER', 'name' => 'Inny projekt', 'manager_id' => $this->manager->id, 'status' => 'active'])
        : Audit::create(['company_id' => $this->company->id, 'number' => 'AU-NEST-OTHER', 'title' => 'Inny audyt', 'manager_id' => $this->manager->id, 'status' => 'draft']);
    $foreign = $other->documentFolders()->create(['name' => 'Obcy rodzic']);
    $this->post(route($kind.'.document-folders.store', $workspace), ['name' => 'Niedozwolony', 'parent_id' => $foreign->id])->assertNotFound();
    expect($workspace->documentFolders()->where('name', 'Niedozwolony')->exists())->toBeFalse();
    $emptyLeaf = $workspace->documentFolders()->where('parent_id', $otherParent->id)->firstOrFail();
    $this->delete(route($kind.'.document-folders.destroy', [$workspace, $emptyLeaf]))->assertRedirect();
    expect($emptyLeaf->fresh())->toBeNull();
})->with(['projects', 'audits']);

test('sharing a parent does not implicitly grant access to subfolder files', function () {
    $child = $this->project->documentFolders()->create(['name' => 'Wewnętrzne', 'parent_id' => $this->folder->id]);
    $file = Document::create(['company_id' => $this->company->id, 'project_id' => $this->project->id, 'project_document_folder_id' => $child->id, 'original_filename' => 'private-child.pdf', 'stored_path' => 'private-child.pdf', 'size' => 100, 'type' => 'upload']);
    $share = $this->folder->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id]);
    $this->get(URL::signedRoute('public.project-documents.show', $share))->assertOk()->assertDontSee('private-child.pdf');
    $this->get(URL::signedRoute('public.project-documents.download', [$share, $file]))->assertNotFound();
});
