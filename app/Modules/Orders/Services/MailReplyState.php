<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\OrderMessage;
use Illuminate\Support\Collection;

class MailReplyState
{
    public function deliveryLabel(OrderMessage $message): string
    {
        $label = match ($message->status) {
            'queued' => 'Oczekuje na wysyłkę',
            'sending' => 'Trwa wysyłanie — wynik niepotwierdzony',
            'sent' => $message->sent_at ? 'Wysłano — przyjęte przez serwer SMTP' : 'Wysyłka niepotwierdzona',
            'failed' => 'Błąd wysyłki — sprawdź folder Wysłane przed ponowieniem',
            default => 'Wysyłka niepotwierdzona',
        };

        return $label.($message->sent_at ? ' · '.$message->sent_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') : '');
    }

    public function summarize(Collection $messages): array
    {
        $ordered = $messages->sortByDesc(fn ($message) => [($message->received_at ?? $message->sent_at ?? $message->created_at)?->timestamp ?? 0, $message->id]);
        $reply = $ordered->first(fn ($message) => $message->direction === 'outgoing');
        if (! $reply) {
            return ['label' => 'Brak zapisanej odpowiedzi kancelarii', 'tone' => 'neutral', 'message_id' => null];
        }
        $sent = $reply->status === 'sent' && $reply->sent_at;
        $label = $sent ? 'Odpowiedź wysłana · '.$reply->sent_at->timezone('Europe/Warsaw')->format('d.m.Y H:i') : $this->deliveryLabel($reply);
        if ($sent && $ordered->first()->id !== $reply->id) {
            $label = 'Klient napisał ponownie · ostatnia odpowiedź: '.$reply->sent_at->timezone('Europe/Warsaw')->format('d.m.Y H:i');
        }

        return ['label' => $label, 'tone' => $sent ? ($ordered->first()->id === $reply->id ? 'sent' : 'waiting') : ($reply->status === 'failed' ? 'failed' : 'waiting'), 'message_id' => $reply->id];
    }
}
