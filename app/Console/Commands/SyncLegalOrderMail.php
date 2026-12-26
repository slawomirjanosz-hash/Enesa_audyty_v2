<?php

namespace App\Console\Commands;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\OrderMailSync;
use Illuminate\Console\Command;

class SyncLegalOrderMail extends Command
{
    protected $signature = 'orders:sync-mail';

    protected $description = 'Zleca pobranie wiadomości dla aktywnych skrzynek modułu Zlecenia';

    public function handle(): int
    {
        if (! CompanySettings::moduleIsEnabled('orders') || ! config('orders.real_mail')) {
            return self::SUCCESS;
        }
        OrderMailbox::where('enabled', true)->whereNotNull('import_from')->each(fn ($box) => app(OrderMailSync::class)->request($box));
        $this->info('Zlecono synchronizację aktywnych skrzynek.');

        return self::SUCCESS;
    }
}
