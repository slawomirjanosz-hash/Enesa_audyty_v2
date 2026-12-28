<?php

use App\Models\Audit;
use App\Models\Company;
use App\Models\Document;
use App\Models\IsoSectionDocument;
use App\Models\User;
use App\Services\AccountPasswordLink;
use App\Services\DocumentFileStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('nested persistent volume migration preserves verified originals and is repeatable', function () {
    $disk = Storage::fake('local');
    $disk->put('legacy/documents/company/original.pdf', '%PDF-original-bytes');
    $source = $disk->path('legacy');
    $mount = $source.'/documents';
    $target = $mount.'/private';
    config(['filesystems.legacy_private_root' => $source, 'filesystems.persistent_mount' => $mount, 'filesystems.disks.local.root' => $target]);
    Storage::forgetDisk('local');
    $this->artisan('documents:prepare-storage')->assertSuccessful();
    $this->artisan('documents:prepare-storage')->assertSuccessful();
    expect(file_get_contents($source.'/documents/company/original.pdf'))->toBe('%PDF-original-bytes')
        ->and(Storage::disk('local')->get('documents/company/original.pdf'))->toBe('%PDF-original-bytes');
    expect(Storage::disk('local')->allFiles())->toHaveCount(2);
    Storage::disk('local')->delete('documents/company/original.pdf');
    $this->artisan('documents:prepare-storage')->assertSuccessful();
    expect(Storage::disk('local')->exists('documents/company/original.pdf'))->toBeFalse();
});

test('document storage refuses a destination outside the persistent mount', function () {
    Storage::fake('local');
    config(['filesystems.persistent_mount' => Storage::disk('local')->path('different-mount')]);
    $this->artisan('documents:prepare-storage')->assertFailed();
});

test('a failed file write never creates a document record or a success response', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->with('projects/1/file.pdf')->andReturn(false);
    $disk->shouldReceive('put')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('local')->andReturn($disk);
    expect(fn () => app(DocumentFileStore::class)->create('projects/1/file.pdf', 'bytes', ['type' => 'upload']))->toThrow(HttpException::class);
    expect(Document::count())->toBe(0);
});

test('password setup links use expiring single use broker tokens bound to the recipient', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $url = app(AccountPasswordLink::class)->for($user);
    $token = basename(parse_url($url, PHP_URL_PATH));
    expect(Password::broker()->tokenExists($user, $token))->toBeTrue()
        ->and(Password::broker()->tokenExists($other, $token))->toBeFalse();
    Password::broker()->deleteToken($user);
    expect(Password::broker()->tokenExists($user, $token))->toBeFalse();
    $url = app(AccountPasswordLink::class)->for($user);
    $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
    expect(Password::broker()->tokenExists($user, basename(parse_url($url, PHP_URL_PATH))))->toBeFalse();
});

test('password links cannot be redirected by a forged request host', function () {
    config(['app.url' => 'https://trusted-company.example.test', 'app.canonical_url' => null]);
    URL::forceRootUrl('https://untrusted.example.test');
    $url = app(AccountPasswordLink::class)->for(User::factory()->create());
    expect($url)->toStartWith('https://trusted-company.example.test/reset-password/')->not->toContain('untrusted');
});

test('recovery restores exact database bytes without rewriting existing files or historical records', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $company = Company::create(['name' => 'Recovery QA', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'title' => 'Recovery QA', 'number' => 'RECOVERY/1', 'status' => 'draft', 'manager_id' => $user->id]);
    $bytes = '%PDF-1.4 original archived bytes';
    $document = IsoSectionDocument::create(['audit_id' => $audit->id, 'section_id' => 'intro', 'scope' => 'client', 'title' => 'Original',
        'stored_path' => 'iso50001/client/original.pdf', 'original_filename' => 'original.pdf', 'mime_type' => 'application/pdf',
        'size' => strlen($bytes), 'content_base64' => base64_encode($bytes), 'uploaded_by' => $user->id]);
    $before = $document->fresh()->getAttributes();
    $this->artisan('documents:recover-copies')->assertSuccessful();
    expect(Storage::disk('local')->exists($document->stored_path))->toBeFalse();
    $this->artisan('documents:recover-copies --apply')->assertSuccessful();
    expect(Storage::disk('local')->get($document->stored_path))->toBe($bytes)
        ->and($document->fresh()->getAttributes())->toBe($before);
    Storage::disk('local')->put($document->stored_path, 'existing file');
    $this->artisan('documents:recover-copies --apply')->assertSuccessful();
    expect(Storage::disk('local')->get($document->stored_path))->toBe('existing file');
});
