<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

test('workspace uploads accept 100 MB and atomically reject oversized batches', function (string $area) {
    Storage::fake('local');
    CompanySettings::create(['name' => 'Upload QA', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm']]);
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($user);
    $company = Company::create(['name' => 'Firma', 'company_type' => 'client', 'status' => 'active']);
    $project = Project::create(['company_id' => $company->id, 'number' => 'PR-UP', 'name' => 'Upload', 'manager_id' => $user->id, 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'AU-UP', 'title' => 'Upload', 'manager_id' => $user->id, 'status' => 'draft']);
    $folder = $project->documentFolders()->create(['name' => 'Modele', 'created_by' => $user->id]);
    $share = $folder->shares()->create(['access_level' => 'upload', 'active' => true, 'created_by' => $user->id]);
    $url = match ($area) {
        'project' => route('projects.documents.store', $project),
        'audit' => route('audits.documents.store', $audit),
        'public' => URL::signedRoute('public.project-documents.upload', $share),
    };
    $file = fn (int $kb) => UploadedFile::fake()->createWithContent('model.nwd', 'Model techniczny')->size($kb);
    $this->post($url, ['files' => [$file(102400)]])->assertRedirect()->assertSessionHasNoErrors();
    expect(Document::count())->toBe(1);
    $document = Document::sole();
    expect((int) $document->size)->toBe(100 * 1024 * 1024);
    Storage::disk('local')->assertExists($document->stored_path);
    $before = Storage::disk('local')->allFiles();
    $this->post($url, ['files' => [$file(1), $file(102401)]])->assertSessionHasErrors('files.1');
    $this->post($url, ['file' => $file(102401)])->assertSessionHasErrors('file');
    expect(Document::count())->toBe(1)->and(Storage::disk('local')->allFiles())->toBe($before);
    if ($area === 'public') {
        $share->update(['access_level' => 'view']);
        $this->post($url, ['files' => [$file(102400)]])->assertForbidden();
    } else {
        $workspace = $area === 'project' ? $project : $audit;
        $module = $area === 'project' ? 'projects' : 'audits';
        $this->get(route($module.'.show', [$workspace, 'tab' => 'documents']))->assertOk()
            ->assertSee('data-document-upload-max-mb="100"', false)->assertSee('100 MB na plik');
    }
})->with(['project', 'audit', 'public']);
