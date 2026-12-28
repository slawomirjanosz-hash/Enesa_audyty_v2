<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    CompanySettings::create(['name' => 'Move QA', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm']]);
    $this->manager = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Firma', 'company_type' => 'client', 'status' => 'active']);
});

function moveWorkspaceFixture($test, string $kind, string $number): Project|Audit
{
    return $kind === 'projects'
        ? Project::create(['number' => $number, 'name' => 'Projekt', 'manager_id' => $test->manager->id, 'company_id' => $test->company->id, 'status' => 'active'])
        : Audit::create(['number' => $number, 'title' => 'Audyt', 'manager_id' => $test->manager->id, 'company_id' => $test->company->id, 'status' => 'draft']);
}

test('moving an existing document between nested folders and root preserves its identity metadata and bytes', function (string $kind) {
    $workspace = moveWorkspaceFixture($this, $kind, 'MOVE/1');
    $ownerField = $kind === 'projects' ? 'project_id' : 'audit_id';
    $field = $kind === 'projects' ? 'project_document_folder_id' : 'audit_document_folder_id';
    $source = $workspace->documentFolders()->create(['name' => 'Stary katalog']);
    $parent = $workspace->documentFolders()->create(['name' => 'Nowy katalog']);
    $target = $workspace->documentFolders()->create(['name' => 'Podkatalog', 'parent_id' => $parent->id]);
    $path = 'move/'.$kind.'/model.nwd';
    Storage::disk('local')->put($path, 'Oryginalny model techniczny');
    $document = Document::create([$ownerField => $workspace->id, $field => $source->id, 'company_id' => $this->company->id, 'type' => 'upload', 'original_filename' => 'model.nwd', 'stored_path' => $path, 'size' => 25, 'uploaded_by' => $this->manager->id]);
    $before = $document->getAttributes();
    $url = route($kind.'.documents.move', [$workspace, $document]);
    $this->actingAs($this->manager)->patchJson($url, [$field => $target->id])->assertOk()
        ->assertJsonPath('id', $document->id)->assertJsonPath('folder_id', $target->id)
        ->assertJsonPath('redirect', route($kind.'.show', [$workspace, 'tab' => 'documents']));
    expect($document->refresh()->$field)->toBe($target->id)
        ->and($document->getAttributes())->toMatchArray(Arr::except($before, [$field, 'updated_at']))
        ->and(Storage::disk('local')->get($path))->toBe('Oryginalny model techniczny')
        ->and(Document::count())->toBe(1);
    $this->patchJson($url, [$field => $target->id])->assertOk();
    $html = $this->get(route($kind.'.show', [$workspace, 'tab' => 'documents']))->assertOk()->getContent();
    expect($html)->toContain('draggable="true"', 'data-document-move-url=', 'data-document-drop-workspace="'.$kind.'-'.$workspace->id.'"');
    if ($dir = getenv('DOCUMENT_MOVE_QA')) {
        file_put_contents($dir.'/'.$kind.'.html', $html);
    }
    $this->patchJson($url, [$field => null])->assertOk()->assertJsonPath('folder_id', null);
    expect($document->refresh()->$field)->toBeNull()->and(Document::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([$path]);
})->with(['projects', 'audits']);

test('document moves reject foreign sources destinations missing targets and read only users', function (string $kind) {
    $workspace = moveWorkspaceFixture($this, $kind, 'MOVE/SCOPED');
    $other = moveWorkspaceFixture($this, $kind, 'MOVE/FOREIGN');
    $ownerField = $kind === 'projects' ? 'project_id' : 'audit_id';
    $field = $kind === 'projects' ? 'project_document_folder_id' : 'audit_document_folder_id';
    $folder = $workspace->documentFolders()->create(['name' => 'Prywatny']);
    $foreign = $other->documentFolders()->create(['name' => 'Obcy']);
    $document = Document::create([$ownerField => $workspace->id, $field => $folder->id, 'company_id' => $this->company->id, 'type' => 'upload', 'original_filename' => 'plik.pdf', 'stored_path' => 'scoped.pdf', 'size' => 5]);
    $this->actingAs($this->manager)->patchJson(route($kind.'.documents.move', [$workspace, $document]), [$field => $foreign->id])->assertNotFound();
    $this->patchJson(route($kind.'.documents.move', [$other, $document]), [$field => null])->assertNotFound();
    $this->patchJson(route($kind.'.documents.move', [$workspace, $document]), [])->assertUnprocessable();
    $this->patchJson(route($kind.'.documents.move', [$workspace, $document]), [$field => -1])->assertNotFound();
    $role = Role::findOrCreate('move_reader_'.$kind);
    foreach ([$kind.'.view', 'documents.view', 'projects.documents.view'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission));
    }
    $reader = User::factory()->create()->assignRole($role);
    if ($kind === 'projects') {
        $workspace->members()->attach($reader);
    }
    $this->actingAs($reader)->patchJson(route($kind.'.documents.move', [$workspace, $document]), [$field => null])->assertForbidden();
    expect($document->refresh()->$field)->toBe($folder->id);
})->with(['projects', 'audits']);

test('moving a project document updates folder link visibility without copying the file or replacing links', function () {
    $project = moveWorkspaceFixture($this, 'projects', 'MOVE/LINKS');
    $first = $project->documentFolders()->create(['name' => 'Pierwszy']);
    $second = $project->documentFolders()->create(['name' => 'Drugi']);
    $a = $first->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id]);
    $b = $second->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id]);
    Storage::disk('local')->put('stable.pdf', 'Zawartość');
    $document = Document::create(['project_id' => $project->id, 'project_document_folder_id' => $first->id, 'type' => 'upload', 'original_filename' => 'stable.pdf', 'stored_path' => 'stable.pdf', 'size' => 9]);
    $old = URL::signedRoute('public.project-documents.download', [$a, $document]);
    $new = URL::signedRoute('public.project-documents.download', [$b, $document]);
    $this->get($old)->assertOk();
    $this->actingAs($this->manager)->patchJson(route('projects.documents.move', [$project, $document]), ['project_document_folder_id' => $second->id])->assertOk();
    $this->get($old)->assertNotFound();
    $this->get($new)->assertOk();
    expect($a->fresh()->token)->toBe($a->token)->and($b->fresh()->token)->toBe($b->token)->and(Document::count())->toBe(1);
});
