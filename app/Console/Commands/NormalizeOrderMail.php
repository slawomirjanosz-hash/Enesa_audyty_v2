<?php

namespace App\Console\Commands;

use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\MailContent;
use App\Modules\Orders\Services\OrderMailNormalizer;
use Illuminate\Console\Command;

class NormalizeOrderMail extends Command
{
    protected $signature = 'orders:normalize-mail {--apply : Zapisz poprawione tematy i niezmienione ręcznie nazwy spraw}';

    protected $description = 'Naprawia odczyt zapisanych tematów MIME bez ponownego tworzenia spraw ani uruchamiania AI';

    public function handle(MailContent $content, OrderMailNormalizer $normalizer): int
    {
        $count = 0;
        OrderMessage::where('direction', 'incoming')->whereNotNull('mailbox_id')->chunkById(100, function ($messages) use ($content, $normalizer, &$count) {
            foreach ($messages as $message) {
                $subject = $content->header($content->rawSubject($message->raw_headers) ?? $message->subject);
                if (mb_substr($subject, 0, 255) !== $message->subject) {
                    if ($this->option('apply')) {
                        $normalizer->repair($message);
                    }
                    $count++;
                }
            }
        });
        $this->info(($this->option('apply') ? 'Poprawiono tematów: ' : 'Tematy do poprawy: ').$count);
        $this->line('Oryginalny zapis pozostaje zachowany. Nie uruchomiono AI ani wysyłki wiadomości.');

        return self::SUCCESS;
    }
}
