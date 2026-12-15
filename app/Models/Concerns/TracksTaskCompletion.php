<?php

namespace App\Models\Concerns;

use App\Models\BoardTask;
use Illuminate\Support\Facades\Schema;

trait TracksTaskCompletion
{
    public static function bootTracksTaskCompletion(): void
    {
        static::saving(function ($task): void {
            if (! Schema::hasColumn($task->getTable(), 'completed_at')) {
                return;
            }
            if ($task->status !== 'done') {
                $task->completed_at = null;
            } elseif (! $task->exists && $task instanceof BoardTask && $task->source_stage_id) {
                $task->completed_at = $task->stage?->completed_at;
            } elseif (! $task->exists || $task->isDirty('status')) {
                $task->completed_at = now('Europe/Warsaw');
            }
        });
    }
}
