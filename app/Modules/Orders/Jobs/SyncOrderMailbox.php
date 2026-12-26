<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\OrderInbox;
use App\Modules\Orders\Services\OrderMailSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncOrderMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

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
        $work = app(OrderMailSync::class);
        if (! CompanySettings::moduleIsEnabled('orders')) {
            $work->mark($this->mailboxId, 'failed');

            return;
        }
        $box = OrderMailbox::find($this->mailboxId);
        if (! $box || (! $box->enabled && ! $this->once) || ! $box->import_from) {
            $work->mark($this->mailboxId, 'failed');

            return;
        }
        $work->mark($this->mailboxId, 'running');
        try {
            $inbox->sync($box);
            $work->mark($this->mailboxId, 'ready');
        } catch (\Throwable $e) {
            $box->update(['sync_status' => 'Błąd pobierania. Sprawdź połączenie, reguły i dane dostępowe.']);
            $work->mark($this->mailboxId, 'failed');
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(OrderMailSync::class)->mark($this->mailboxId, 'failed');
        OrderMailbox::whereKey($this->mailboxId)->update(['sync_status' => 'Pobieranie przerwano. Sprawdź połączenie i spróbuj ponownie.']);
    }
}
