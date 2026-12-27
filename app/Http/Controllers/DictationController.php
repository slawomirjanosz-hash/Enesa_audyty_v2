<?php

namespace App\Http\Controllers;

use App\Jobs\TranscribeDictation;
use App\Models\DictationRecording;
use App\Models\User;
use App\Services\DictationTranscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class DictationController extends Controller
{
    private function identity(Request $r): array
    {
        if ($r->user()) {
            abort_unless($r->user()->is_active, 403);

            return ['user_id' => $r->user()->id];
        }
        abort_unless($r->query('guest') && $r->hasValidSignature(), 401);
        $key = hash('sha256', $r->session()->getId());
        abort_unless(hash_equals($key, (string) $r->query('guest')), 403);

        return ['guest_key' => $key];
    }

    private function link(string $name, DictationRecording $record, array $identity): string
    {
        return isset($identity['guest_key'])
            ? URL::temporarySignedRoute($name, $record->expires_at, ['recording' => $record->id, 'guest' => $identity['guest_key']])
            : route($name, $record->id);
    }

    public function store(Request $r, DictationTranscriber $transcriber)
    {
        $identity = $this->identity($r);
        abort_unless($transcriber->available(), 503, 'Serwer dyktowania jest chwilowo niedostępny. Spróbuj ponownie później.');
        $r->validate(['audio' => 'required|file|min:1|max:5120']);
        $record = Cache::lock('dictation-upload:'.hash('sha256', json_encode($identity)), 10)->block(3, fn () => DB::transaction(function () use ($r, $identity) {
            if ($r->user()) {
                User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            }
            abort_if(DictationRecording::where($identity)->whereIn('status', ['queued', 'processing'])->where('expires_at', '>', now())->exists(),
                429, 'Poprzednie nagranie jest jeszcze przetwarzane.');
            $record = DictationRecording::create($identity + ['id' => (string) Str::uuid(), 'status' => 'queued',
                'audio' => base64_encode($r->file('audio')->get()), 'expires_at' => now()->addMinutes(15)]);
            TranscribeDictation::dispatch($record->id)->afterCommit();

            return $record;
        }));

        return response()->json(['status_url' => $this->link('dictation.show', $record, $identity), 'cancel_url' => $this->link('dictation.destroy', $record, $identity)], 202)
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $r, string $recording)
    {
        $record = DictationRecording::where($this->identity($r))->where('expires_at', '>', now())->findOrFail($recording);

        return response()->json(['status' => $record->status, 'text' => $record->status === 'ready' ? $record->transcript : null, 'error' => $record->error])
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $r, string $recording)
    {
        $record = DictationRecording::where($this->identity($r))->findOrFail($recording);
        $record->update(['status' => 'cancelled', 'audio' => null, 'transcript' => null]);

        return response()->noContent();
    }
}
