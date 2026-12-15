<?php

use App\Models\Company;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    $this->manager = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'Klient dokumentów', 'status' => 'active']);
    $this->project = Project::create(['number' => 'SHARE/ACCESS', 'name' => 'Dokumenty od klienta', 'company_id' => $this->company->id, 'manager_id' => $this->manager->id, 'status' => 'active']);
    $this->folder = $this->project->documentFolders()->create(['name' => 'Dane od klienta', 'created_by' => $this->manager->id]);
    $this->share = $this->folder->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id, 'expires_at' => now()->addDays(7)]);
    $this->url = URL::signedRoute('public.project-documents.show', $this->share);
    $this->uploadUrl = URL::signedRoute('public.project-documents.upload', $this->share);
    $this->accessUrl = route('projects.document-folders.shares.update', [$this->project, $this->folder, $this->share]);
    $this->actingAs($this->manager);
});

test('one existing link switches between read only and anonymous uploads without changing its address or expiry', function () {
    $expiry = $this->share->expires_at->toDateTimeString();
    Auth::logout();
    $read = $this->get($this->url)->assertOk()->assertSee('Tylko odczyt')->assertDontSee('name="files[]"', false);
    $this->post($this->uploadUrl, ['files' => [UploadedFile::fake()->create('blocked.pdf', 1, 'application/pdf')]])->assertForbidden();
    $this->actingAs($this->manager)->patch($this->accessUrl, ['access_level' => 'upload'])->assertSessionHas('success');
    expect(URL::signedRoute('public.project-documents.show', $this->share->fresh()))->toBe($this->url)
        ->and($this->share->fresh()->expires_at->toDateTimeString())->toBe($expiry);
    $private = $this->get(route('projects.show', [$this->project, 'tab' => 'documents']))->assertOk()->assertSee('Tylko odczyt')->assertSee('Odczyt i edycja')->assertSee('Zapisz uprawnienia');
    Auth::logout();
    $write = $this->get($this->url)->assertOk()->assertSee('Odczyt i edycja')->assertSee('name="files[]"', false);
    $this->post($this->uploadUrl, ['files' => [UploadedFile::fake()->create('rysunek.pdf', 2, 'application/pdf'), UploadedFile::fake()->create('dane.xlsx', 2, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]])->assertRedirect($this->url)->assertSessionHasNoErrors();
    $documents = Document::where('project_document_folder_id', $this->folder->id)->get();
    expect($documents)->toHaveCount(2);
    foreach ($documents as $document) {
        expect($document->project_id)->toBe($this->project->id)->and($document->company_id)->toBe($this->company->id)->and($document->storage_owner_id)->toBe($this->manager->id)->and($document->uploaded_by)->toBeNull();
        Storage::disk('local')->assertExists($document->stored_path);
    }
    $this->actingAs($this->manager)->patch($this->accessUrl, ['access_level' => 'view'])->assertSessionHas('success');
    Auth::logout();
    $this->get($this->url)->assertOk()->assertSee('Tylko odczyt')->assertDontSee('name="files[]"', false)->assertSee('rysunek.pdf');
    $this->post($this->uploadUrl, ['files' => [UploadedFile::fake()->create('denied.pdf', 1, 'application/pdf')]])->assertForbidden();
    $this->get(URL::signedRoute('public.project-documents.download', [$this->share, $documents->first()]))->assertOk();
    expect(Document::count())->toBe(2);
    if ($dir = getenv('DOCUMENT_SHARE_QA')) {
        file_put_contents($dir.'/share-read.html', $read->getContent());
        file_put_contents($dir.'/share-write.html', $write->getContent());
        file_put_contents($dir.'/share-private.html', $private->getContent());
    }
});

test('share permissions cannot be changed by readers or through a foreign folder or project', function () {
    $reader = User::factory()->create();
    $role = Role::findOrCreate('share-reader');
    foreach (['projects.view', 'projects.documents.view'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission));
    }
    $reader->assignRole($role);
    $this->project->members()->attach($reader);
    $this->actingAs($reader)->patch($this->accessUrl, ['access_level' => 'upload'])->assertForbidden();
    $this->actingAs($this->manager)->patch($this->accessUrl, ['access_level' => 'admin'])->assertSessionHasErrors('access_level');
    $other = Project::create(['number' => 'SHARE/OTHER', 'name' => 'Obcy projekt', 'status' => 'active']);
    $foreign = $other->documentFolders()->create(['name' => 'Prywatne']);
    $this->patch(route('projects.document-folders.shares.update', [$other, $this->folder, $this->share]), ['access_level' => 'upload'])->assertNotFound();
    $this->patch(route('projects.document-folders.shares.update', [$this->project, $foreign, $this->share]), ['access_level' => 'upload'])->assertNotFound();
    $foreignShare = $foreign->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $this->manager->id]);
    $this->patch(route('projects.document-folders.shares.update', [$this->project, $this->folder, $foreignShare]), ['access_level' => 'upload'])->assertNotFound();
    expect($this->share->fresh()->access_level)->toBe('view')->and($foreignShare->fresh()->access_level)->toBe('view');
});

test('changing permission does not reactivate expired or revoked links and signed URLs remain mandatory', function () {
    foreach ([['active' => false], ['expires_at' => now()->subMinute()]] as $disabled) {
        $this->share->update(['active' => true, 'expires_at' => now()->addDay()] + $disabled);
        $this->share->update($disabled);
        $expiry = $this->share->fresh()->expires_at->toDateTimeString();
        $this->patch($this->accessUrl, ['access_level' => 'upload', 'active' => true, 'expires_at' => now()->addYear(), 'created_by' => null])->assertSessionHas('success');
        expect($this->share->fresh()->isAvailable())->toBeFalse()->and($this->share->fresh()->expires_at->toDateTimeString())->toBe($expiry);
        $this->get($this->url)->assertStatus(410);
        $this->post($this->uploadUrl, ['files' => [UploadedFile::fake()->create('no.pdf', 1, 'application/pdf')]])->assertStatus(410);
    }
    $this->get(route('public.project-documents.show', $this->share))->assertForbidden();
    $this->post(route('public.project-documents.upload', $this->share), [])->assertForbidden();
});

test('public upload shows validation errors for each file and never stores a rejected batch', function () {
    $this->share->update(['access_level' => 'upload']);
    Auth::logout();
    $this->from($this->url)->post($this->uploadUrl, ['files' => [UploadedFile::fake()->createWithContent('program.exe', "MZ\x00executable")]])->assertSessionHasErrors('files.0');
    $this->get($this->url)->assertOk()->assertSee('role="alert"', false);
    expect(Document::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});
