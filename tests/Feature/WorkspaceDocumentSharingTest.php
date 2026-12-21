<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditorAccessService;
use App\Services\WorkspaceDocumentSharing;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    CompanySettings::create(['name' => 'Udostępnienia', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm', 'dashboard']]);
    $this->manager = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->reader = User::factory()->create()->assignRole(Role::findOrCreate('shared_documents_reader'));
    $this->other = User::factory()->create()->assignRole(Role::findOrCreate('shared_documents_reader'));
    foreach ([$this->reader, $this->other] as $user) {
        foreach (['projects.view', 'audits.view'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name));
        }
    }
    $this->company = Company::create(['name' => 'Firma udostępnień', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['number' => 'SHARE/P', 'name' => 'Projekt udostępnień', 'company_id' => $this->company->id, 'manager_id' => $this->manager->id, 'status' => 'active']);
    $this->audit = Audit::create(['number' => 'SHARE/A', 'title' => 'Audyt udostępnień', 'company_id' => $this->company->id, 'manager_id' => $this->manager->id, 'status' => 'draft']);
    foreach ([$this->project, $this->audit] as $owner) {
        $owner->members()->attach([$this->reader->id, $this->other->id]);
    }
    $this->actingAs($this->manager);
});

function workspaceSharingDocument($test, string $kind, ?int $folder = null, string $name = 'widoczny.pdf'): Document
{
    $path = $kind.'/'.$name;
    Storage::disk('local')->put($path, '%PDF-test');

    return Document::create([$kind.'_id' => $test->$kind->id, $kind.'_document_folder_id' => $folder, 'company_id' => $test->company->id, 'original_filename' => $name, 'stored_path' => $path, 'size' => 100, 'type' => 'upload', 'uploaded_by' => $test->manager->id]);
}

function workspaceSharingUpdate($test, string $kind, $resource, array $users = [], ?string $version = null)
{
    return $test->put(route('workspace-document-sharing.update', [$kind, $test->$kind->id, $resource instanceof Document ? 'document' : 'folder', $resource->id]), [
        'user_ids' => $users, 'share_version' => $version ?? app(WorkspaceDocumentSharing::class)->version($resource),
    ]);
}

test('empty documents tab reveals no unshared folder names files counts or external links', function (string $kind) {
    $owner = $this->$kind;
    $folder = $owner->documentFolders()->create(['name' => 'POUFNY KATALOG']);
    workspaceSharingDocument($this, $kind, $folder->id, 'POUFNY_PLIK.pdf');
    $owner->documentLinks()->create(['name' => 'POUFNY LINK', 'url' => 'https://example.com/secret']);
    $this->actingAs($this->reader)->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$owner, 'tab' => 'documents']))
        ->assertOk()->assertSee('Dokumenty')->assertSee('Widzisz tylko dokumenty i katalogi udostępnione Tobie')
        ->assertDontSee('POUFNY KATALOG')->assertDontSee('POUFNY_PLIK.pdf')->assertDontSee('POUFNY LINK')->assertDontSee('example.com/secret');
})->with(['project', 'audit']);

test('folder sharing includes descendants empty folders and future files without leaking siblings or ancestors', function (string $kind) {
    $owner = $this->$kind;
    $parent = $owner->documentFolders()->create(['name' => 'Ukryty rodzic']);
    $folder = $owner->documentFolders()->create(['name' => 'Wspólny katalog', 'parent_id' => $parent->id]);
    $child = $owner->documentFolders()->create(['name' => 'Pusty podkatalog', 'parent_id' => $folder->id]);
    $sibling = $owner->documentFolders()->create(['name' => 'Ukryty sąsiad', 'parent_id' => $parent->id]);
    $file = workspaceSharingDocument($this, $kind, $folder->id);
    $secret = workspaceSharingDocument($this, $kind, $sibling->id, 'sekret.pdf');
    workspaceSharingUpdate($this, $kind, $folder, [$this->reader->id])->assertSessionHasNoErrors();
    $new = workspaceSharingDocument($this, $kind, $child->id, 'nowy-plik.pdf');
    $this->actingAs($this->reader);
    $this->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$owner, 'tab' => 'documents']))
        ->assertOk()->assertSee('Wspólny katalog')->assertSee('Pusty podkatalog')->assertSee('nowy-plik.pdf')->assertSee('widoczny.pdf')
        ->assertDontSee('Ukryty rodzic')->assertDontSee('Ukryty sąsiad')->assertDontSee('sekret.pdf')->assertDontSee('data-document-create-open="share-users', false);
    foreach ([$file, $new] as $document) {
        $this->get(route($kind.'s.documents.download', [$owner, $document]))->assertOk();
        $this->get(route('documents.download', $document))->assertOk();
    }
    $this->get(route($kind.'s.documents.download', [$owner, $secret]))->assertForbidden();
    $this->get(route('documents.download', $secret))->assertForbidden();
    $this->actingAs($this->other)->get(route($kind.'s.documents.download', [$owner, $file]))->assertForbidden();
})->with(['project', 'audit']);

test('individual file shares show only that file and revocation immediately removes all download paths', function (string $kind) {
    $folder = $this->$kind->documentFolders()->create(['name' => 'Ukryta nazwa katalogu']);
    $file = workspaceSharingDocument($this, $kind, $folder->id);
    workspaceSharingDocument($this, $kind, $folder->id, 'inne.pdf');
    workspaceSharingUpdate($this, $kind, $file, [$this->reader->id])->assertSessionHasNoErrors();
    $this->actingAs($this->reader)->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$this->$kind, 'tab' => 'documents']))
        ->assertOk()->assertSee('widoczny.pdf')->assertDontSee('inne.pdf')->assertDontSee('Ukryta nazwa katalogu');
    $this->actingAs($this->manager);
    workspaceSharingUpdate($this, $kind, $file)->assertSessionHasNoErrors();
    $this->actingAs($this->reader)->get(route($kind.'s.documents.download', [$this->$kind, $file]))->assertForbidden();
    $this->get(route('documents.download', $file))->assertForbidden();
})->with(['project', 'audit']);

test('sharing requires the explicit checkbox even for editors and operational full access', function () {
    $folder = $this->project->documentFolders()->create(['name' => 'Katalog do delegacji']);
    $file = workspaceSharingDocument($this, 'project', $folder->id);
    foreach (['projects.edit', 'projects.documents.view', 'projects.documents.manage', 'system.full_access'] as $name) {
        $this->reader->givePermissionTo(Permission::findOrCreate($name));
    }
    $this->actingAs($this->reader);
    workspaceSharingUpdate($this, 'project', $file, [$this->other->id])->assertForbidden();
    $this->post(route('projects.document-folders.shares.store', [$this->project, $folder]), ['access_level' => 'view'])->assertForbidden();
    $this->reader->givePermissionTo('documents.share');
    workspaceSharingUpdate($this, 'project', $file, [$this->other->id])->assertSessionHasNoErrors();
    $this->get(route('projects.show', $this->project))->assertOk()->assertSee('Udostępnij użytkownikom');
    $this->reader->revokePermissionTo('documents.share');
    workspaceSharingUpdate($this, 'project', $file)->assertForbidden();
    expect($file->userGrants()->count())->toBe(1);
});

test('a shared reader can only delegate resources they can actually read', function () {
    $folder = $this->project->documentFolders()->create(['name' => 'Niedostępny katalog']);
    $shared = workspaceSharingDocument($this, 'project', $folder->id);
    $secret = workspaceSharingDocument($this, 'project', $folder->id, 'nieudostepniony.pdf');
    workspaceSharingUpdate($this, 'project', $shared, [$this->reader->id]);
    $this->reader->givePermissionTo('documents.share');
    $this->actingAs($this->reader);
    workspaceSharingUpdate($this, 'project', $secret, [$this->other->id])->assertForbidden();
    workspaceSharingUpdate($this, 'project', $folder, [$this->other->id])->assertForbidden();
    workspaceSharingUpdate($this, 'project', $shared, [$this->reader->id, $this->other->id])->assertSessionHasNoErrors();
    expect($secret->userGrants()->count())->toBe(0)->and($folder->userGrants()->count())->toBe(0);
});

test('normal document access remains independent of shares and rejects editing through a shared read grant', function (string $kind) {
    $file = workspaceSharingDocument($this, $kind);
    $permission = $kind === 'project' ? 'projects.documents.view' : 'documents.view';
    $this->reader->givePermissionTo(Permission::findOrCreate($permission));
    $this->actingAs($this->reader)->get(route($kind.'s.documents.download', [$this->$kind, $file]))->assertOk();
    $this->get(route($kind === 'project' ? 'projects.show' : 'audits.show', [$this->$kind, 'tab' => 'documents']))->assertSee('widoczny.pdf');
    $this->delete(route($kind.'s.documents.destroy', [$this->$kind, $file]))->assertForbidden();
    $this->reader->revokePermissionTo($permission);
    $this->actingAs($this->manager);
    workspaceSharingUpdate($this, $kind, $file, [$this->reader->id]);
    $this->actingAs($this->reader)->delete(route($kind.'s.documents.destroy', [$this->$kind, $file]))->assertForbidden();
})->with(['project', 'audit']);

test('scope revocation inactive clients foreign resources and stale forms cannot widen access', function () {
    $file = workspaceSharingDocument($this, 'project');
    $version = app(WorkspaceDocumentSharing::class)->version($file);
    workspaceSharingUpdate($this, 'project', $file, [$this->reader->id])->assertSessionHasNoErrors();
    workspaceSharingUpdate($this, 'project', $file, [], $version)->assertStatus(409);
    $this->project->members()->detach($this->reader);
    $this->actingAs($this->reader)->get(route('documents.download', $file))->assertForbidden();
    $this->get(route('projects.documents.download', [$this->project, $file]))->assertForbidden();
    $this->actingAs($this->manager);
    $inactive = User::factory()->create(['is_active' => false])->assignRole(Role::findOrCreate('shared_documents_reader'));
    workspaceSharingUpdate($this, 'project', $file, [$inactive->id])->assertSessionHasErrors('user_ids');
    $client = User::factory()->create()->assignRole(Role::findOrCreate('client_user'));
    workspaceSharingUpdate($this, 'project', $file, [$client->id])->assertSessionHasErrors('user_ids');
    $this->put(route('workspace-document-sharing.update', ['audit', $this->audit->id, 'document', $file->id]), ['share_version' => app(WorkspaceDocumentSharing::class)->version($file)])->assertNotFound();
    expect($file->userGrants()->pluck('user_id')->all())->toBe([$this->reader->id]);
});

test('global document scope and sorting contain only authorized shared entries', function () {
    $a = workspaceSharingDocument($this, 'project', null, 'A.pdf');
    $z = workspaceSharingDocument($this, 'project', null, 'Z.pdf');
    $secret = workspaceSharingDocument($this, 'project', null, 'HIDDEN.pdf');
    foreach ([$a, $z] as $file) {
        workspaceSharingUpdate($this, 'project', $file, [$this->reader->id]);
    }
    $this->reader->givePermissionTo(Permission::findOrCreate('documents.view'));
    $this->actingAs($this->reader);
    $this->get(route('documents.index', ['table_sort' => 'name', 'table_direction' => 'asc']))->assertOk()->assertSeeInOrder(['A.pdf', 'Z.pdf'])->assertDontSee('HIDDEN.pdf');
    $this->get(route('documents.index', ['table_sort' => 'name', 'table_direction' => 'desc']))->assertOk()->assertSeeInOrder(['Z.pdf', 'A.pdf'])->assertDontSee('HIDDEN.pdf');
    $ids = app(AuditorAccessService::class)->scopeDocumentsVisibleTo(Document::query(), $this->reader)->pluck('id')->all();
    expect($ids)->toContain($a->id, $z->id)->not->toContain($secret->id);
});

test('sharing permission is editable in the existing user permission matrix', function () {
    $this->get(route('settings.users.index'))->assertOk()->assertSee('Udostępnianie dokumentów i katalogów innym użytkownikom')->assertSee('documents.share');
});

test('revoking an inherited grant respects independent file access and new folder contents', function () {
    $folder = $this->project->documentFolders()->create(['name' => 'Wspólny']);
    $file = workspaceSharingDocument($this, 'project', $folder->id);
    $inherited = workspaceSharingDocument($this, 'project', $folder->id, 'tylko-katalog.pdf');
    workspaceSharingUpdate($this, 'project', $folder, [$this->reader->id]);
    workspaceSharingUpdate($this, 'project', $file, [$this->reader->id]);
    workspaceSharingUpdate($this, 'project', $folder);
    $this->actingAs($this->reader)->get(route('projects.documents.download', [$this->project, $file]))->assertOk();
    $this->get(route('projects.documents.download', [$this->project, $inherited]))->assertForbidden();
    $this->get(route('documents.index'))->assertForbidden();
});

test('read only accounts and disabled workspace modules cannot grant or consume shared access', function () {
    $file = workspaceSharingDocument($this, 'project');
    workspaceSharingUpdate($this, 'project', $file, [$this->reader->id]);
    $this->reader->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->reader->givePermissionTo('documents.share');
    $this->actingAs($this->reader);
    workspaceSharingUpdate($this, 'project', $file, [$this->reader->id, $this->other->id])->assertForbidden();
    CompanySettings::first()->update(['enabled_modules' => ['documents', 'crm']]);
    $this->reader->revokePermissionTo('system.full_read_only');
    $this->get(route('documents.download', $file))->assertForbidden();
    $this->get(route('projects.documents.download', [$this->project, $file]))->assertForbidden();
});

test('shared file names in the global index do not expose hidden ancestor paths or counts', function () {
    $parent = $this->project->documentFolders()->create(['name' => 'Tajny kontrakt']);
    $folder = $this->project->documentFolders()->create(['name' => 'Ukryty podkatalog', 'parent_id' => $parent->id]);
    $file = workspaceSharingDocument($this, 'project', $folder->id);
    workspaceSharingDocument($this, 'project', $folder->id, 'niewidoczny.pdf');
    workspaceSharingUpdate($this, 'project', $file, [$this->reader->id]);
    $this->reader->givePermissionTo(Permission::findOrCreate('documents.view'));
    $this->actingAs($this->reader)->get(route('documents.index'))->assertOk()->assertSee('widoczny.pdf')
        ->assertDontSee('Tajny kontrakt')->assertDontSee('Ukryty podkatalog')->assertDontSee('niewidoczny.pdf');
});

test('converted image previews use the same live sharing boundaries as downloads', function (string $kind) {
    config(['documents.image_converter' => 'sharing-test-converter']);
    Process::preventStrayProcesses();
    Process::fake(function ($process) {
        $arguments = $process->command;
        $path = substr(end($arguments), 5);
        $image = imagecreatetruecolor(2, 2);
        imagejpeg($image, $path);
        imagedestroy($image);

        return Process::result();
    });
    $file = workspaceSharingDocument($this, $kind, null, 'zdjecie.heic');
    $secret = workspaceSharingDocument($this, $kind, null, 'ukryte.heic');
    workspaceSharingUpdate($this, $kind, $file, [$this->reader->id]);
    $this->actingAs($this->reader);
    foreach ([route($kind.'s.documents.download', [$this->$kind, $file, 'preview' => 'image']), route('documents.download', [$file, 'preview' => 'image'])] as $url) {
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        @unlink($response->baseResponse->getFile()->getPathname());
    }
    $this->get(route($kind.'s.documents.download', [$this->$kind, $secret, 'preview' => 'image']))->assertForbidden();
    $this->actingAs($this->manager);
    workspaceSharingUpdate($this, $kind, $file);
    $this->actingAs($this->reader)->get(route('documents.download', [$file, 'preview' => 'image']))->assertForbidden();
    Process::assertRanTimes(fn ($process) => $process->command[0] === 'sharing-test-converter', 2);
})->with(['project', 'audit']);
