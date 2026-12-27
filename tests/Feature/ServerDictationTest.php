<?php

use App\Jobs\TranscribeDictation;
use App\Models\DictationRecording;
use App\Models\User;
use App\Services\DictationTranscriber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Queue::fake();
    $this->speaker = User::factory()->create(['is_active' => true]);
    $this->speaker->assignRole(Role::findOrCreate('auditor'));
    $this->actingAs($this->speaker);
    $this->engine = Mockery::mock(DictationTranscriber::class)->makePartial();
    $this->engine->shouldReceive('available')->andReturn(true);
    $this->app->instance(DictationTranscriber::class, $this->engine);
});

function dictationAudio(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('speech.webm', str_repeat('private-audio', 100));
}

test('recorded audio is encrypted queued separately and only its owner can retrieve the encrypted result', function () {
    config(['queue.default' => 'sync']);
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertAccepted()->assertJsonStructure(['status_url', 'cancel_url']);
    $record = DictationRecording::firstOrFail();
    expect(DB::table('dictation_recordings')->value('audio'))->not->toContain('private-audio')->not->toBe(base64_encode(str_repeat('private-audio', 100)));
    Queue::assertPushed(TranscribeDictation::class, fn ($job) => $job->connection === 'dictation' && $job->queue === 'dictation' && $job->recordingId === $record->id);
    expect(config('queue.connections.dictation.driver'))->toBe('database');
    expect(config('queue.connections.dictation.retry_after'))->toBeGreaterThan((new TranscribeDictation($record->id))->timeout);
    $this->engine->shouldReceive('transcribe')->once()->with($record->id, str_repeat('private-audio', 100))->andReturn('Przygotuj dokument dla klienta.');
    (new TranscribeDictation($record->id))->handle($this->engine);
    expect($record->fresh()->audio)->toBeNull()->and($record->fresh()->transcript)->toBe('Przygotuj dokument dla klienta.');
    expect(DB::table('dictation_recordings')->value('transcript'))->not->toContain('Przygotuj dokument');
    $this->getJson(route('dictation.show', $record->id))->assertOk()->assertJsonPath('text', 'Przygotuj dokument dla klienta.');
    $other = User::factory()->create(['is_active' => true]);
    $this->actingAs($other)->getJson(route('dictation.show', $record->id))->assertNotFound();
    $this->deleteJson(route('dictation.destroy', $record->id))->assertNotFound();
    $this->actingAs($this->speaker)->deleteJson(route('dictation.destroy', $record->id))->assertNoContent();
    expect($record->fresh()->transcript)->toBeNull();
});

test('guest read only oversized duplicate and unavailable uploads cannot start transcription', function () {
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertAccepted();
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertStatus(429);
    Queue::assertPushed(TranscribeDictation::class, 1);
    $this->postJson(route('dictation.store'), ['audio' => UploadedFile::fake()->create('oversized.webm', 5121)])->assertUnprocessable();
    $this->speaker->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->actingAs($this->speaker->fresh())->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertForbidden();
    auth()->logout();
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertUnauthorized();
    $this->actingAs(User::factory()->create(['is_active' => true]));
    $unavailable = Mockery::mock(DictationTranscriber::class);
    $unavailable->shouldReceive('available')->andReturn(false);
    $this->app->instance(DictationTranscriber::class, $unavailable);
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertStatus(503);
    Queue::assertPushed(TranscribeDictation::class, 1);
});

test('cancelled inactive and expired requests never run the engine and failures erase audio without leaking errors', function () {
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertAccepted();
    $record = DictationRecording::firstOrFail();
    $this->deleteJson(route('dictation.destroy', $record->id))->assertNoContent();
    $this->engine->shouldNotReceive('transcribe');
    (new TranscribeDictation($record->id))->handle($this->engine);
    expect($record->fresh()->audio)->toBeNull();
    $record->refresh()->update(['status' => 'queued', 'audio' => base64_encode('PRIVATE'), 'expires_at' => now()->subMinute()]);
    (new TranscribeDictation($record->id))->handle($this->engine);
    expect($record->fresh()->status)->toBe('failed')->and($record->fresh()->audio)->toBeNull();
    $this->getJson(route('dictation.show', $record->id))->assertNotFound();
    $this->artisan('dictation:prune')->assertSuccessful();
    expect(DictationRecording::count())->toBe(0);
});

test('engine failure and worker timeout remove private data and leave a safe actionable status', function () {
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertAccepted();
    $record = DictationRecording::firstOrFail();
    $this->engine->shouldReceive('transcribe')->once()->andThrow(new RuntimeException('PRIVATE_AUDIO_AND_LOGS'));
    (new TranscribeDictation($record->id))->handle($this->engine);
    $this->getJson(route('dictation.show', $record->id))->assertOk()->assertJsonPath('status', 'failed')->assertDontSee('PRIVATE_AUDIO_AND_LOGS');
    expect($record->fresh()->audio)->toBeNull()->and($record->fresh()->transcript)->toBeNull();
    $record->update(['status' => 'processing', 'audio' => base64_encode('PRIVATE')]);
    (new TranscribeDictation($record->id))->failed(new RuntimeException('PRIVATE_TIMEOUT'));
    expect($record->fresh()->audio)->toBeNull()->and($record->fresh()->status)->toBe('failed');
});

test('private temporary files are cleaned and paths outside a recording cannot be selected', function () {
    $engine = new DictationTranscriber;
    expect(fn () => $engine->directory('../outside'))->toThrow(RuntimeException::class);
    $id = (string) Str::uuid();
    $dir = $engine->directory($id);
    mkdir($dir, 0700, true);
    file_put_contents($dir.'/input.audio', 'private');
    file_put_contents($dir.'/recording.wav', 'private');
    file_put_contents($dir.'/result.txt', 'private');
    $engine->cleanup($id);
    expect(is_dir($dir))->toBeFalse();
});

test('public form grants require both a valid expiring signature and the same browser session', function () {
    auth()->logout();
    $this->withSession(['dictation_guest_test' => true]);
    $guest = hash('sha256', session()->getId());
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $url = URL::temporarySignedRoute('dictation.store', now()->addMinutes(15), ['guest' => $guest]);
    $response = $this->postJson($url, ['audio' => dictationAudio()])->assertAccepted();
    $record = DictationRecording::firstOrFail();
    expect($record->user_id)->toBeNull()->and($record->guest_key)->toBe($guest);
    $this->getJson($response->json('status_url'))->assertOk()->assertJsonPath('status', 'queued');
    $this->engine->shouldReceive('transcribe')->once()->andReturn('Dokument dla klienta.');
    (new TranscribeDictation($record->id))->handle($this->engine);
    $this->getJson($response->json('status_url'))->assertOk()->assertJsonPath('text', 'Dokument dla klienta.');
    $invalidSession = URL::temporarySignedRoute('dictation.show', now()->addMinutes(15), ['recording' => $record->id, 'guest' => str_repeat('0', 64)]);
    $this->getJson($invalidSession)->assertForbidden();
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertUnauthorized();
    $this->deleteJson($response->json('cancel_url'))->assertNoContent();
    expect($record->fresh()->transcript)->toBeNull();
});

test('revoked user access and cancellation during inference never publish a transcript', function () {
    $this->postJson(route('dictation.store'), ['audio' => dictationAudio()])->assertAccepted();
    $record = DictationRecording::firstOrFail();
    $this->engine->shouldReceive('transcribe')->once()->andReturnUsing(function () use ($record) {
        $record->refresh()->update(['status' => 'cancelled', 'audio' => null]);

        return 'Wynik po anulowaniu';
    });
    (new TranscribeDictation($record->id))->handle($this->engine);
    expect($record->fresh()->transcript)->toBeNull()->and($record->fresh()->status)->toBe('cancelled');
    $record->refresh()->update(['status' => 'queued', 'audio' => base64_encode('PRIVATE')]);
    $this->speaker->update(['is_active' => false]);
    (new TranscribeDictation($record->id))->handle($this->engine);
    expect($record->fresh()->audio)->toBeNull()->and($record->fresh()->status)->toBe('failed');
});
