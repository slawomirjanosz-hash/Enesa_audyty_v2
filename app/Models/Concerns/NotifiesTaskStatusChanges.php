<?php

namespace App\Models\Concerns;

use App\Mail\TaskStatusChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

trait NotifiesTaskStatusChanges
{
    public static function bootNotifiesTaskStatusChanges(): void
    {
        static::updated(function ($task): void {
            if (! $task->notify_creator_on_status_change || ! $task->wasChanged('status')) {
                return;
            }
            $creator = $task->createdBy()->first();
            if (! $creator || $creator->trashed() || ! $creator->is_active || ! $creator->email) {
                return;
            }
            $mail = new TaskStatusChanged($task->title, $task->getRawOriginal('status'), $task->status, auth()->user()?->name);
            $email = $creator->email;
            DB::afterCommit(function () use ($email, $mail): void {
                try {
                    Mail::to($email)->send($mail);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        });
    }
}
