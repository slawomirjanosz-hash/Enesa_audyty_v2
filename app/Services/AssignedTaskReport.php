<?php

namespace App\Services;

use App\Models\BoardTask;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssignedTaskReport
{
    public function forUser(User $user): Collection
    {
        $queries = [
            app(PersonalBoardService::class)->crm($user),
            app(BoardAccessService::class)->visible($user)->where(fn ($query) => $query->whereNull('calendar_kind')->orWhere('calendar_kind', 'task')),
        ];
        $rows = collect();
        foreach ($queries as $query) {
            $responsible = $query->getModel() instanceof BoardTask ? 'assignee' : 'assignedUser';
            $tasks = $query->withTrashed()->with(['project', 'audit', 'participants' => fn ($people) => $people->withTrashed(), $responsible => fn ($people) => $people->withTrashed()])
                ->where('created_by', $user->id)
                ->where(fn (Builder $assigned) => $assigned->where('assigned_to', '!=', $user->id)
                    ->orWhereHas('participants', fn ($people) => $people->where('users.id', '!=', $user->id)))
                ->where(fn (Builder $state) => $state->where('status', 'done')
                    ->orWhere(fn (Builder $overdue) => $overdue->whereNull('deleted_at')->where('status', '!=', 'done')->whereDate('due_date', '<', today('Europe/Warsaw'))))
                ->orderByRaw("COALESCE(completed_at, CASE WHEN status = 'done' THEN updated_at ELSE due_date END) DESC")
                ->orderByDesc('id')->limit(50)->get();
            $rows = $rows->concat($tasks);
        }

        return $rows->sortByDesc(fn ($task) => ($task->completed_at ?? ($task->status === 'done' ? $task->updated_at : $task->due_date))?->getTimestamp() ?? 0)
            ->take(50)->values()->map(fn ($task) => $this->entry($task));
    }

    private function entry(Task|BoardTask $task): array
    {
        $due = $task->due_date ? CarbonImmutable::instance($task->due_date)->setTimezone('Europe/Warsaw')->startOfDay() : null;
        $completed = $task->completed_at ? CarbonImmutable::instance($task->completed_at) : null;
        if (! $completed && $task->status === 'done' && app(TaskCompletionService::class)->complete($task)) {
            foreach ($task->completion_confirmations ?? [] as $timestamp) {
                try {
                    $date = CarbonImmutable::parse($timestamp);
                    if (! $completed || $date->gt($completed)) {
                        $completed = $date;
                    }
                } catch (\Exception) {
                    // Older records may contain an unusable confirmation timestamp.
                }
            }
        }
        $tone = 'neutral';
        if ($task->status !== 'done') {
            $days = (int) $due->diffInDays(today('Europe/Warsaw'), false);
            $message = 'jest po terminie o '.$days.($days === 1 ? ' dzień' : ' dni');
            $tone = 'overdue';
        } elseif (! $completed) {
            $message = 'wykonane — brak daty wykonania';
        } elseif (! $due) {
            $message = 'wykonane — bez ustalonego terminu';
            $tone = 'done';
        } else {
            $days = max(0, (int) $due->diffInDays($completed->setTimezone('Europe/Warsaw')->startOfDay(), false));
            $message = $days ? 'wykonane z opóźnieniem o '.$days.($days === 1 ? ' dzień' : ' dni') : 'wykonane w terminie';
            $tone = $days ? 'late' : 'done';
        }

        return [
            'id' => $task->id,
            'title' => $task->title,
            'people' => collect([$task instanceof BoardTask ? $task->assignee : $task->assignedUser])->filter()->merge($task->participants)->unique('id')->pluck('name')->join(', '),
            'source_name' => $task->project?->name ?? $task->audit?->title ?? '',
            'source' => $task->project ? 'Projekt '.$task->project->number : ($task->audit ? 'Audyt '.$task->audit->number : 'CRM'),
            'message' => $message,
            'tone' => $tone,
        ];
    }
}
