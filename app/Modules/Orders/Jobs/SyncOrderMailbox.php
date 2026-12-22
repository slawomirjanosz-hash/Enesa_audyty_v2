<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\OrderInbox;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncOrderMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public int $uniqueFor = 600;

    public function __construct(public int $mailboxId, public bool $once = false)
    {
        $this->onQueue('orders-mail');
    }

    public function uniqueId(): string
    {
        return 'orders-mailbox-'.$this->mailboxId;
    }

    public function handle(OrderInbox $inbox): void
    {
        if (! CompanySettings::moduleIsEnabled('orders')) {
            return;
        }
        $box = OrderMailbox::find($this->mailboxId);
        if (! $box || (! $box->enabled && ! $this->once) || ! $box->import_from) {
            return;
        }
        try {
            $inbox->sync($box);
        } catch (\Throwable $e) {
            $box->update(['sync_status' => 'Błąd pobierania. Sprawdź połączenie, reguły i dane dostępowe.']);
        }
    }
}
