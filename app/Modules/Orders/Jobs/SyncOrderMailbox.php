<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\OrderInbox;
use App\Modules\Orders\Services\OrderMailSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncOrderMailbox implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function backoff(): array
    {
        return [60, 180];
    }

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 1200;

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
            Log::warning('orders.mail.sync_failed', ['mailbox_id' => $this->mailboxId, 'error_type' => get_class($e)]);
            if ($this->job && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
                $work->mark($this->mailboxId, 'queued');
                $delays = $this->backoff();
                $this->release($delays[min(max(0, $this->attempts() - 1), count($delays) - 1)]);
            } else {
                $work->mark($this->mailboxId, 'failed');
                if ($this->job) {
                    $this->fail($e);
                }
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        Log::warning('orders.mail.sync_exhausted', ['mailbox_id' => $this->mailboxId, 'error_type' => $exception ? get_class($exception) : 'unknown']);
        app(OrderMailSync::class)->mark($this->mailboxId, 'failed');
        OrderMailbox::whereKey($this->mailboxId)->update(['sync_status' => 'Pobieranie przerwano. Sprawdź połączenie i spróbuj ponownie.']);
    }
}
