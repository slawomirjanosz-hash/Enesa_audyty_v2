<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class InternalChatNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $senderName, public int $conversationId, public bool $taskQuestion) {}

    public function build()
    {
        // The application's mail-copy policy also applies here. Keep message content in the authenticated chat.
        return $this->subject($this->taskQuestion ? 'Nowe pytanie o zadanie' : 'Nowa wiadomość na czacie')
            ->view('emails.internal-chat');
    }
}
