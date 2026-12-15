<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\CompanySettings;
use App\Models\GoogleCalendarConnection;
use App\Models\GoogleCalendarItem;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleCalendarService
{
    public const SCOPE = 'https://www.googleapis.com/auth/calendar.app.created';

    public function configured(): bool
    {
        return filled(config('services.google_calendar.client_id')) && filled(config('services.google_calendar.client_secret'));
    }

    public function redirectUri(): string
    {
        return config('services.google_calendar.redirect_uri') ?: route('calendar.google.callback');
    }

    public function canConnect(User $user): bool
    {
        return $user->is_active && ! $user->hasFullReadOnlyAccess()
            && ! $user->hasAnyRole(['client_admin', 'client_user'])
            && $user->getRoleNames()->isNotEmpty()
            && CompanySettings::moduleIsEnabled('calendar')
            && ($user->hasRole('superadmin') || $user->canAny(['system.full_access', 'calendar.view']));
    }

    public function eligible(User $user, Task|BoardTask $entry): bool
    {
        if (! $this->canConnect($user) || ! $entry->due_date || $entry->trashed()) {
            return false;
        }
        if ($entry instanceof BoardTask) {
            if ($entry->isCalendarEntry()) {
                return $entry->assigned_to === $user->id;
            }
            $owner = $entry->project ?? $entry->audit;

            return $owner && $entry->assignedToUser($user->id) && app(BoardAccessService::class)->view($user, $owner);
        }
        $card = $entry->scheduleCard;
        if ($entry->schedule_card_created && (! $card || $card->trashed())) {
            return false;
        }
        $assigned = (int) $entry->assigned_to === $user->id || $entry->participants->contains('id', $user->id)
            || ($card && $card->participants->contains('id', $user->id));
        if (! $assigned) {
            return false;
        }
        if ($entry->project_id) {
            return $entry->project && app(BoardAccessService::class)->view($user, $entry->project);
        }
        if ($entry->audit_id) {
            return $entry->audit && app(BoardAccessService::class)->view($user, $entry->audit);
        }

        return ! $entry->audit_id && CompanySettings::moduleIsEnabled('crm')
            && (app(AuditorAccessService::class)->hasFullViewAccess($user) || $user->canAny(['crm.view', 'crm.tasks.own.manage', 'crm.tasks.team.manage']));
    }

    public function entries(User $user, string $month): Collection
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $tasks = Task::with(['participants', 'project', 'scheduleCard.participants'])
            ->whereBetween('due_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereHas('participants', fn ($p) => $p->whereKey($user->id))
                ->orWhereHas('scheduleCard.participants', fn ($p) => $p->whereKey($user->id)))
            ->get();
        $meetings = app(BoardAccessService::class)->mine($user)->whereNull('source_stage_id')
            ->whereBetween('due_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->get();

        return $tasks->toBase()->concat($meetings)->filter(fn ($entry) => $this->eligible($user, $entry))
            ->sortBy(fn ($entry) => $entry->due_date->format('Y-m-d').' '.($entry->scheduled_time ?? '00:00').' '.$entry->title);
    }

    public function source(string $type, int $id): Task|BoardTask|null
    {
        return match ($type) {
            'task' => Task::find($id),
            'meeting' => BoardTask::find($id),
            default => null,
        };
    }

    public function token(array $data): array
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(20)->post('https://oauth2.googleapis.com/token', $data + [
            'client_id' => config('services.google_calendar.client_id'),
            'client_secret' => config('services.google_calendar.client_secret'),
        ]);
        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw new RuntimeException('Połączenie z Google wymaga ponownego zatwierdzenia.');
        }

        return $response->json();
    }

    public function api(GoogleCalendarConnection $connection, string $method, string $path, array $data = []): Response
    {
        if ($connection->expires_at->lte(now()->addMinute())) {
            $this->refreshToken($connection);
        }
        $send = fn () => Http::withToken($connection->access_token)->acceptJson()->connectTimeout(5)->timeout(20)
            ->send($method, 'https://www.googleapis.com/calendar/v3/'.$path, $data ? ['json' => $data] : []);
        $response = $send();
        if ($response->status() === 401) {
            $this->refreshToken($connection);
            $response = $send();
        }

        return $response;
    }

    private function refreshToken(GoogleCalendarConnection $connection): void
    {
        $tokens = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $connection->refresh_token]);
        $connection->update(['access_token' => $tokens['access_token'], 'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600))]);
    }

    public function sync(GoogleCalendarConnection $connection): bool
    {
        if (! $this->configured()) {
            return false;
        }
        $lock = Cache::lock('google-calendar-user:'.$connection->user_id, 300);
        if (! $lock->get()) {
            return false;
        }
        try {
            $connection->refresh();
            $user = $connection->user;
            $items = $connection->items()->orderBy('id')->get();
            foreach ($items as $item) {
                $entry = $this->source($item->source_type, $item->source_id);
                if (! $item->enabled || ! $user || ! $entry || ! $this->eligible($user, $entry)) {
                    $this->removeEvent($connection, $item);
                    $item->delete();

                    continue;
                }
                if (! $connection->calendar_id) {
                    $response = $this->api($connection, 'POST', 'calendars', [
                        'summary' => (CompanySettings::first()?->name ?: config('app.name')).' — praca', 'timeZone' => 'Europe/Warsaw',
                    ]);
                    if (! $response->successful() || ! is_string($response->json('id'))) {
                        throw new RuntimeException;
                    }
                    $connection->update(['calendar_id' => $response->json('id')]);
                }
                $payload = $this->payload($entry);
                $hash = hash('sha256', json_encode($payload));
                if ($item->event_id && $item->payload_hash === $hash) {
                    continue;
                }
                $eventId = $item->event_id ?: hash('sha256', $connection->event_namespace.':'.$item->id.':'.$item->source_type.':'.$item->source_id);
                $path = 'calendars/'.rawurlencode($connection->calendar_id).'/events';
                $response = $item->event_id ? $this->api($connection, 'PUT', $path.'/'.$eventId, $payload)
                    : $this->api($connection, 'POST', $path, ['id' => $eventId] + $payload);
                if ($response->status() === 409) {
                    $response = $this->api($connection, 'PUT', $path.'/'.$eventId, $payload);
                }
                // Google keeps deleted event IDs reserved. Persist a replacement before retrying.
                if (in_array($response->status(), [404, 410], true)) {
                    $eventId = hash('sha256', (string) Str::uuid());
                    $item->update(['event_id' => $eventId, 'payload_hash' => null]);
                    $response = $this->api($connection, 'POST', $path, ['id' => $eventId] + $payload);
                }
                if (! $response->successful()) {
                    throw new RuntimeException;
                }
                $item->update(['event_id' => $eventId, 'payload_hash' => $hash]);
            }
            $connection->update(['synced_at' => now(), 'sync_error' => null]);

            return true;
        } catch (\Throwable) {
            // Never log provider response bodies: they can contain credentials or calendar content.
            $connection->update(['sync_error' => 'Nie udało się zsynchronizować. Spróbujemy ponownie automatycznie; jeśli problem trwa, połącz Google ponownie.']);

            return false;
        } finally {
            $lock->release();
        }
    }

    private function removeEvent(GoogleCalendarConnection $connection, GoogleCalendarItem $item): void
    {
        if (! $item->event_id || ! $connection->calendar_id) {
            return;
        }
        $response = $this->api($connection, 'DELETE', 'calendars/'.rawurlencode($connection->calendar_id).'/events/'.$item->event_id);
        if (! $response->successful() && ! in_array($response->status(), [404, 410], true)) {
            throw new RuntimeException;
        }
    }

    public function payload(Task|BoardTask $entry): array
    {
        $date = $entry->due_date->format('Y-m-d');
        $time = $entry->scheduled_time;
        $status = $entry instanceof Task && $entry->scheduleCard ? $entry->scheduleCard->status : $entry->status;
        $url = route('board.open', ['kind' => $entry instanceof Task ? 'task' : 'meeting', 'id' => $entry->id]);
        $payload = ['summary' => ($status === 'done' ? '✓ ' : '').$entry->title,
            'description' => 'Otwórz zadanie w aplikacji: '.$url,
            'source' => ['title' => 'Otwórz zadanie w aplikacji', 'url' => $url],
            'reminders' => ['useDefault' => true]];
        if ($time) {
            $start = CarbonImmutable::parse($date.' '.substr($time, 0, 5), 'Europe/Warsaw');
            $payload['start'] = ['dateTime' => $start->toRfc3339String(), 'timeZone' => 'Europe/Warsaw'];
            $payload['end'] = ['dateTime' => $start->addHour()->toRfc3339String(), 'timeZone' => 'Europe/Warsaw'];
        } else {
            $payload['start'] = ['date' => $date];
            $payload['end'] = ['date' => CarbonImmutable::parse($date)->addDay()->toDateString()];
        }

        return $payload;
    }
}
