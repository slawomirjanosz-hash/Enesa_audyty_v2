<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderDocumentAttachments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOrderReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $messageId)
    {
        $this->onQueue('orders');
    }

    public function handle(MailProvider $provider): void
    {
        if (! CompanySettings::moduleIsEnabled('orders')) {
            return;
        }
        if (! OrderMessage::whereKey($this->messageId)->where('status', 'queued')->whereHas('order')->update(['status' => 'sending'])) {
            return;
        }
        $message = OrderMessage::findOrFail($this->messageId);
        try {
            app(OrderDocumentAttachments::class)->files($message);
            if (! $message->mailbox || ! $message->mailbox->enabled) {
                throw new \RuntimeException('MAILBOX_DISABLED');
            }
            $provider->send($message->mailbox, $message);
            $message->update(['status' => 'sent', 'sent_at' => now()]);
            OrderEvent::record($message->order, 'sent', 'Serwer SMTP przyjął odpowiedź do '.$message->recipient.'.');
        } catch (\Throwable $e) {
            $message->update(['status' => 'failed', 'sent_at' => null]);
            OrderEvent::record($message->order, 'send_failed', 'Nie potwierdzono wysyłki SMTP. Przed ponowną wysyłką sprawdź skrzynkę nadawczą.');
        }
    }
}
