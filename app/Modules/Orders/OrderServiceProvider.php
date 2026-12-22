<?php

namespace App\Modules\Orders;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Services\ImapSmtpProvider;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderAccess;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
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
        config(['document-engine.home_route' => 'orders.home', 'document-engine.home_label' => 'Asystent kancelarii']);
        Gate::define('document-engine.use', fn ($user) => $user->is_active && CompanySettings::moduleIsEnabled('orders') && app(OrderAccess::class)->allowed($user));
        Gate::define('document-templates.manage', fn ($user) => app(OrderAccess::class)->allowed($user, 'orders.settings'));
        foreach (['view', 'manage'] as $ability) {
            Gate::define('generated-documents.'.$ability, function ($user, $document) use ($ability) {
                if ($document->subject_type !== 'legal-order' || ! $user->is_active || ! CompanySettings::moduleIsEnabled('orders')) {
                    return false;
                }
                $order = LegalOrder::find($document->subject_id);

                return $order && ($ability !== 'manage' || ! in_array($order->status, ['completed', 'cancelled'], true)) && app(OrderAccess::class)->{$ability}($user, $order);
            });
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('orders:sync-mail')->everyMinute()->withoutOverlapping();
        });
    }
}
