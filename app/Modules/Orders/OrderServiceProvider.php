<?php

namespace App\Modules\Orders;

use App\Modules\Orders\Services\ImapSmtpProvider;
use App\Modules\Orders\Services\MailProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class OrderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(MailProvider::class, ImapSmtpProvider::class);
        if (config('orders.profile') === 'law') {
            $this->app['config']->set('permission.cache.key', 'enesa.law.permission.cache');
        }
    }

    public function boot(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('orders:sync-mail')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
