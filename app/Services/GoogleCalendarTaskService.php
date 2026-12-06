<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\GoogleCalendarConnection;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class GoogleCalendarTaskService
{
    public function __construct(private GoogleCalendarService $google) {}

    public function canonical(Task|BoardTask $entry): Task|BoardTask
    {
        if ($entry instanceof BoardTask && $entry->source_stage_id) {
            if ($entry->relationLoaded('stage') && $entry->stage?->id === (int) $entry->source_stage_id) {
                return $entry->stage;
            }

            return Task::find($entry->source_stage_id) ?? $entry;
        }

        return $entry;
    }

    public function key(Task|BoardTask $entry): string
    {
        return ($entry instanceof Task ? 'task' : 'meeting').':'.$entry->id;
    }

    /** Called only inside the caller's authorized task-save transaction. An unchecked box never changes a user's selection. */
    public function assign(Task|BoardTask $entry, User $actor, bool $enabled, string $bag = 'default'): void
    {
        if (! $enabled) {
            return;
        }
        $entry = $this->canonical($entry);
        $recipient = User::find($entry->assigned_to);
        $owner = $entry->project ?? $entry->audit;
        $canAssign = $actor->id === (int) $entry->assigned_to
            || ($owner ? app(BoardAccessService::class)->manage($actor, $owner)
                : (app(AuditorAccessService::class)->hasFullAccess($actor) || $actor->can('crm.tasks.team.manage')));
        abort_unless($canAssign, 403);
        $connection = $recipient ? GoogleCalendarConnection::where('user_id', $recipient->id)->first() : null;
        if (! $this->google->configured() || ! $recipient || ! $connection || ! $this->google->eligible($recipient, $entry)) {
            throw ValidationException::withMessages(['google_calendar_sync' => 'Aby dodać zadanie do Google, wybierz osobę z połączonym kalendarzem i podaj termin. Osoba musi mieć dostęp do tego zadania.'])->errorBag($bag);
        }
        $connection->items()->updateOrCreate(['source_type' => $entry instanceof Task ? 'task' : 'meeting', 'source_id' => $entry->id], ['enabled' => true]);
    }

    public function controls(Task|BoardTask $entry, User $user): ?array
    {
        if (! $this->google->configured() || ! $this->google->canConnect($user)) {
            return null;
        }
        $state = request()->attributes->get('google_calendar_task_controls');
        if ($state === null) {
            $connection = GoogleCalendarConnection::where('user_id', $user->id)->first(['id']);
            $state = ['connected' => (bool) $connection, 'items' => $connection?->items()->get()->keyBy(fn ($item) => $item->source_type.':'.$item->source_id)];
            request()->attributes->set('google_calendar_task_controls', $state);
        }
        if (! $state['connected']) {
            return null;
        }
        $entry = $this->canonical($entry);
        if (! $this->google->eligible($user, $entry)) {
            return null;
        }

        return ['type' => $entry instanceof Task ? 'task' : 'meeting', 'id' => $entry->id, 'enabled' => (bool) $state['items']?->get($this->key($entry))?->enabled];
    }

    public function connectedUserIds(): array
    {
        if (! $this->google->configured()) {
            return [];
        }
        if (! request()->attributes->has('google_calendar_assignment_users')) {
            $ids = GoogleCalendarConnection::with('user.roles')->get(['id', 'user_id'])
                ->filter(fn ($connection) => $connection->user && $this->google->canConnect($connection->user))->pluck('user_id')->all();
            request()->attributes->set('google_calendar_assignment_users', $ids);
        }

        return request()->attributes->get('google_calendar_assignment_users');
    }
}
