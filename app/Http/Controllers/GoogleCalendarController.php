<?php

namespace App\Http\Controllers;

use App\Models\GoogleCalendarConnection;
use App\Models\Task;
use App\Services\GoogleCalendarService;
use App\Services\GoogleCalendarTaskService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleCalendarController extends Controller
{
    public function index(Request $request, GoogleCalendarService $google)
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $data['month'] ?? now('Europe/Warsaw')->format('Y-m');
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->first();
        $selected = $connection?->items()->get()->keyBy(fn ($item) => $item->source_type.':'.$item->source_id) ?? collect();
        $entries = $google->entries($request->user(), $month);

        return response()->view('calendar.google', compact('connection', 'selected', 'entries', 'month', 'google'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request, GoogleCalendarService $google)
    {
        abort_unless($google->canConnect($request->user()), 403);
        abort_unless($google->configured(), 503, 'Administrator musi skonfigurować połączenie z Google Calendar.');
        $state = Str::random(64);
        $verifier = Str::random(96);
        $request->session()->put('google_calendar_oauth', ['state' => $state, 'verifier' => $verifier,
            'user_id' => $request->user()->id, 'version' => (int) $request->user()->session_version, 'expires' => now()->addMinutes(10)->timestamp]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google_calendar.client_id'), 'redirect_uri' => $google->redirectUri(),
            'response_type' => 'code', 'scope' => GoogleCalendarService::SCOPE, 'access_type' => 'offline', 'prompt' => 'consent select_account',
            'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
        ]))->header('Cache-Control', 'no-store');
    }

    public function callback(Request $request, GoogleCalendarService $google)
    {
        abort_if($request->session()->has('support_user_preview'), 403);
        abort_unless($google->canConnect($request->user()) && $google->configured(), 403);
        $state = $request->session()->pull('google_calendar_oauth');
        abort_unless(is_array($state) && is_string($request->query('state'))
            && hash_equals($state['state'] ?? '', $request->query('state'))
            && ($state['user_id'] ?? null) === $request->user()->id && ($state['version'] ?? null) === (int) $request->user()->session_version
            && ($state['expires'] ?? 0) > now()->timestamp, 403, 'Połączenie wygasło. Rozpocznij je ponownie z kalendarza.');
        if ($request->has('error')) {
            return redirect()->route('calendar.google.index')->with('error', 'Nie udzielono zgody na połączenie z Google.');
        }
        $request->validate(['code' => ['required', 'string', 'max:4096']]);
        $lock = Cache::lock('google-calendar-user:'.$request->user()->id, 300);
        if (! $lock->get()) {
            return redirect()->route('calendar.google.index')->with('error', 'Połączenie jest aktualizowane. Spróbuj ponownie.');
        }
        try {
            $tokens = $google->token(['code' => $request->query('code'), 'code_verifier' => $state['verifier'],
                'redirect_uri' => $google->redirectUri(), 'grant_type' => 'authorization_code']);
            if (empty($tokens['refresh_token']) || (isset($tokens['scope']) && ! in_array(GoogleCalendarService::SCOPE, explode(' ', $tokens['scope']), true))) {
                throw new \RuntimeException;
            }
            // A reconnect may use a different Google account: never reuse its predecessor's calendar ID.
            DB::transaction(function () use ($request, $tokens) {
                $connection = GoogleCalendarConnection::updateOrCreate(['user_id' => $request->user()->id], [
                    'access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token'],
                    'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                    'event_namespace' => (string) Str::uuid(), 'calendar_id' => null, 'synced_at' => null, 'sync_error' => null,
                ]);
                $connection->items()->update(['event_id' => null, 'payload_hash' => null]);
            });
        } catch (\Throwable) {
            return redirect()->route('calendar.google.index')->with('error', 'Nie udało się połączyć Google. Spróbuj ponownie i zatwierdź dostęp do kalendarza aplikacji.');
        } finally {
            $lock->release();
        }

        return redirect()->route('calendar.google.index')->with('success', 'Połączono Google. Wybierz wpisy do synchronizacji.');
    }

    public function select(Request $request, GoogleCalendarService $google)
    {
        abort_unless($google->canConnect($request->user()), 403);
        $data = $request->validate(['source_type' => ['required', 'in:task,meeting'], 'source_id' => ['required', 'integer', 'min:1'], 'enabled' => ['required', 'boolean']]);
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->firstOrFail();
        $entry = $google->source($data['source_type'], $data['source_id']);
        if ($entry) {
            $entry = app(GoogleCalendarTaskService::class)->canonical($entry);
            $data['source_type'] = $entry instanceof Task ? 'task' : 'meeting';
            $data['source_id'] = $entry->id;
        }
        if ($data['enabled']) {
            abort_unless($entry && $google->eligible($request->user(), $entry), 403);
            $connection->items()->updateOrCreate(['source_type' => $data['source_type'], 'source_id' => $data['source_id']], ['enabled' => true]);
        } else {
            $connection->items()->where('source_type', $data['source_type'])->where('source_id', $data['source_id'])->update(['enabled' => false]);
        }

        $message = $data['enabled'] ? 'Wpis wybrany. Pojawi się w Google w ciągu kilku minut.' : 'Synchronizacja wpisu wyłączona. Jego kopia zostanie usunięta z Google w ciągu kilku minut.';
        if ($request->expectsJson()) {
            return response()->json(['enabled' => (bool) $data['enabled'], 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function sync(Request $request, GoogleCalendarService $google)
    {
        abort_unless($google->canConnect($request->user()), 403);
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->firstOrFail();
        $ok = $google->sync($connection);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Kalendarz Google został zaktualizowany.' : 'Aktualizacja nie została zakończona. Spróbujemy ponownie automatycznie.');
    }

    public function disconnect(Request $request)
    {
        $connection = GoogleCalendarConnection::where('user_id', $request->user()->id)->firstOrFail();
        $lock = Cache::lock('google-calendar-user:'.$connection->user_id, 300);
        abort_unless($lock->get(), 409, 'Poczekaj na zakończenie synchronizacji i spróbuj ponownie.');
        try {
            try {
                Http::asForm()->connectTimeout(5)->timeout(15)->post('https://oauth2.googleapis.com/revoke', ['token' => $connection->refresh_token]);
            } catch (\Throwable) {
                // Removing local credentials always stops further access from this application.
            }
            $connection->delete();
            $request->session()->forget('google_calendar_oauth');
        } finally {
            $lock->release();
        }

        return redirect()->route('calendar.google.index')->with('success', 'Odłączono Google. Dotychczasowy kalendarz pozostał na Twoim koncie Google.');
    }
}
