<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

test('image metadata recognizes mixed extensions and MIME without classifying PDF or engineering files as photos', function (array $data, ?string $format) {
    expect((new Document($data))->imagePreviewFormat())->toBe($format);
})->with([
    [['original_filename' => 'Zdjęcie.JPEG'], 'jpeg'], [['original_filename' => 'x.PNG'], 'png'], [['original_filename' => 'x.heif'], 'heic'],
    [['original_filename' => 'x.TIFF'], 'tiff'], [['mime_type' => 'image/webp'], 'webp'], [['original_filename' => 'x.svg'], 'svg'],
    [['original_filename' => 'x.avif'], 'avif'], [['original_filename' => 'x.pdf'], null], [['original_filename' => 'x.dwg'], null],
]);

beforeEach(function () {
    Storage::fake('local');
    Process::preventStrayProcesses();
    config(['documents.image_converter' => 'test-image-converter']);
});

test('project audit company and global lists share image previews and keep downloads and PDFs separate', function () {
    CompanySettings::create(['name' => 'Zdjęcia', 'enabled_modules' => ['projects', 'audits', 'documents', 'crm', 'dashboard']]);
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $company = Company::create(['name' => 'Klient zdjęć', 'company_type' => 'client']);
    $project = Project::create(['company_id' => $company->id, 'name' => 'Galeria', 'number' => 'PR-PHOTO', 'status' => 'active', 'manager_id' => $user->id]);
    $audit = Audit::create(['company_id' => $company->id, 'title' => 'Galeria', 'number' => 'AU-PHOTO', 'status' => 'draft', 'manager_id' => $user->id]);
    $photo = Document::create(['company_id' => $company->id, 'project_id' => $project->id, 'original_filename' => 'Zdjęcie.PNG', 'stored_path' => 'photo.png', 'type' => 'upload', 'size' => 80]);
    $scan = Document::create(['company_id' => $company->id, 'audit_id' => $audit->id, 'original_filename' => 'Skan.tif', 'stored_path' => 'scan.tif', 'type' => 'upload', 'size' => 80]);
    foreach ([route('projects.show', [$project, 'tab' => 'documents']), route('audits.show', [$audit, 'tab' => 'documents']), route('companies.show', $company), route('documents.index')] as $url) {
        $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new DOMXPath($dom);
        expect($xpath->query('//*[@id="image-modal"]')->length)->toBe(1)
            ->and($xpath->query('//a[@data-image-preview]')->length)->toBeGreaterThan(0)
            ->and($xpath->query('//a[@data-image-preview and @data-pdf-preview]')->length)->toBe(0);
        if ($url === route('documents.index')) {
            expect($xpath->query('//a[@data-image-source and contains(@data-image-source,"preview=image")]')->length)->toBe(1)
                ->and($xpath->query('//a[@title="Pobierz" and @data-image-preview]')->length)->toBe(0);
        }
    }
});

test('converted previews use bounded explicit decoders and preserve access and signed folder boundaries', function () {
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $project = Project::create(['number' => 'PREVIEW', 'name' => 'Projekt', 'manager_id' => $user->id, 'status' => 'active']);
    $folder = $project->documentFolders()->create(['name' => 'Zdjęcia']);
    $photo = Document::create(['project_id' => $project->id, 'project_document_folder_id' => $folder->id, 'original_filename' => 'Telefon.heic', 'stored_path' => 'phone.heic', 'type' => 'upload']);
    Storage::disk('local')->put('phone.heic', 'test HEIC bytes');
    Process::fake(function ($process) {
        $arguments = $process->command;
        expect($arguments)->toContain('heic:'.Storage::disk('local')->path('phone.heic').'[0]', '128MiB', '256MiB', '2400x2400>');
        expect($process->timeout)->toBe(20);
        $target = substr(end($arguments), 5);
        $image = imagecreatetruecolor(2, 2);
        imagejpeg($image, $target);
        imagedestroy($image);

        return Process::result();
    });
    $response = $this->actingAs($user)->get(route('projects.documents.download', [$project, $photo, 'preview' => 'image']))
        ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(exif_imagetype($response->baseResponse->getFile()->getPathname()))->toBe(IMAGETYPE_JPEG);
    @unlink($response->baseResponse->getFile()->getPathname());
    $other = Project::create(['number' => 'FOREIGN', 'name' => 'Inny', 'status' => 'active']);
    $this->get(route('projects.documents.download', [$other, $photo, 'preview' => 'image']))->assertNotFound();
    $share = $folder->shares()->create(['access_level' => 'view', 'active' => true, 'created_by' => $user->id]);
    Auth::logout();
    $signed = URL::signedRoute('public.project-documents.download', [$share, $photo, 'preview' => 'image']);
    $response = $this->get($signed)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    @unlink($response->baseResponse->getFile()->getPathname());
    $this->get(URL::signedRoute('public.project-documents.download', [$share, $photo]).'&preview=image')->assertForbidden();
    $share->update(['expires_at' => now()->subMinute()]);
    $this->get($signed)->assertStatus(410);
    Process::assertRanTimes(fn ($process) => $process->command[0] === 'test-image-converter', 2);
});

test('unreadable previews fail without leaking converter output and clean up temporary files', function () {
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $company = Company::create(['name' => 'Klient obrazu', 'company_type' => 'client']);
    $photo = Document::create(['company_id' => $company->id, 'original_filename' => 'bad.tif', 'stored_path' => 'bad.tif', 'type' => 'upload']);
    Storage::disk('local')->put('bad.tif', 'broken');
    Process::fake(['*' => Process::result(errorOutput: 'private-path secret internal details', exitCode: 1)]);
    $this->actingAs($user)->get(route('documents.download', [$photo, 'preview' => 'image']))->assertStatus(422)->assertDontSee('private-path');
    $reader = User::factory()->create()->assignRole(Role::findOrCreate('auditor'));
    $this->actingAs($reader)->get(route('documents.download', [$photo, 'preview' => 'image']))->assertForbidden();
    Process::assertRanTimes(fn ($process) => $process->command[0] === 'test-image-converter', 1);
});

test('client audit previews cannot cross the company or audit document boundary', function () {
    $company = Company::create(['name' => 'Klient', 'status' => 'active']);
    $foreign = Company::create(['name' => 'Inny klient', 'status' => 'active']);
    $client = User::factory()->create()->assignRole(Role::findOrCreate('client_admin'));
    $client->companies()->attach($company);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'CLIENT-PHOTO', 'title' => 'Zdjęcia klienta', 'status' => 'draft']);
    $other = Audit::create(['company_id' => $foreign->id, 'number' => 'FOREIGN-PHOTO', 'title' => 'Obce zdjęcia', 'status' => 'draft']);
    $photo = Document::create(['company_id' => $company->id, 'audit_id' => $audit->id, 'original_filename' => 'scan.tif', 'stored_path' => 'scan.tif', 'type' => 'upload']);
    Storage::disk('local')->put('scan.tif', 'broken');
    Process::fake(['*' => Process::result(exitCode: 1)]);
    $this->actingAs($client)->get(route('client.audits.documents.download', [$audit, $photo, 'preview' => 'image']))->assertStatus(422);
    $this->get(route('client.audits.documents.download', [$other, $photo, 'preview' => 'image']))->assertNotFound();
    Process::assertRanTimes(fn ($process) => $process->command[0] === 'test-image-converter', 1);
});
