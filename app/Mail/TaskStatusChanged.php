<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

class TaskStatusChanged extends Mailable
{
    use Queueable;

    public function __construct(public string $taskTitle, public string $previousStatus, public string $currentStatus, public ?string $changedBy) {}

    public function build()
    {
        return $this->subject('Zmiana statusu zadania: '.$this->taskTitle)
            ->view('emails.task-status-changed');
    }
}
