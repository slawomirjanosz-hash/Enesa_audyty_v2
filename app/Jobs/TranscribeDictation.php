<?php

namespace App\Jobs;

use App\Models\DictationRecording;
use App\Models\User;
use App\Services\DictationTranscriber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class TranscribeDictation implements ShouldQueue
{
    use Queueable;

    public int $tries = 30;

    public int $timeout = 170;

    public bool $failOnTimeout = true;

    public function __construct(public string $recordingId)
    {
        $this->onConnection('dictation');
        $this->onQueue('dictation');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('dictation-engine'))->shared()->releaseAfter(10)->expireAfter(180)];
    }

    public function handle(DictationTranscriber $transcriber): void
    {
        $record = DictationRecording::find($this->recordingId);
        if (! $record || $record->status !== 'queued') {
            return;
        }
        $user = User::find($record->user_id);
        if (($record->user_id && (! $user || ! $user->is_active || $user->hasFullReadOnlyAccess())) || (! $record->user_id && ! filled($record->guest_key)) || $record->expires_at->isPast()) {
            $this->failed(null);

            return;
        }
        $record->update(['status' => 'processing']);
        try {
            $audio = base64_decode($record->audio ?? '', true);
            if ($audio === false || $audio === '') {
                throw new \RuntimeException('EMPTY_RECORDING');
            }
            $text = $transcriber->transcribe($record->id, $audio);
            DictationRecording::whereKey($record->id)->where('status', 'processing')->update([
                'status' => 'ready', 'audio' => null,
                // Query-builder updates do not apply encrypted model casts.
                'transcript' => encrypt($text, false),
            ]);
        } catch (\Throwable $e) {
            $this->failed($e);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(DictationTranscriber::class)->cleanup($this->recordingId);
        DictationRecording::whereKey($this->recordingId)->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'audio' => null, 'transcript' => null,
            'error' => 'Nie udało się rozpoznać nagrania. Mów wyraźnie, nagraj maksymalnie minutę i spróbuj ponownie.',
        ]);
    }
}
