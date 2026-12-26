<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderMailSync;
use App\Modules\Orders\Services\OrderWorkStatus;
use Illuminate\Http\Request;

class OrderWorkController extends Controller
{
    private function check(Request $r, ?LegalOrder $order): void
    {
        abort_unless(app(OrderAccess::class)->allowed($r->user()), 403);
        if ($order) {
            app(OrderAccess::class)->authorize($r->user(), $order);
        }
    }

    public function status(Request $r, ?LegalOrder $order = null)
    {
        $this->check($r, $order);
        $service = app(OrderWorkStatus::class);
        $receive = $service->receiveState($r->user(), $order);

        return response()->json(['receive' => collect($receive)->except('mailboxes'),
            'activity_html' => view('orders.work-activity', ['activities' => $service->activities($r->user(), $order)])->render()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function receive(Request $r, ?LegalOrder $order = null)
    {
        $this->check($r, $order);
        abort_unless(app(OrderAccess::class)->allowed($r->user(), 'orders.settings'), 403);
        $state = app(OrderWorkStatus::class)->receiveState($r->user(), $order);
        abort_unless($state['allowed'], 422, $state['reason'] ?? '');
        foreach ($state['mailboxes'] as $box) {
            app(OrderMailSync::class)->request($box);
        }
        $message = 'Zlecono odbiór poczty z dotychczasowym zakresem dat i regułami nadawców.';

        return $r->expectsJson() ? response()->json(['message' => $message], 202)
            : redirect($order ? route('orders.show', [$order, 'tab' => 'messages']) : route('orders.area', 'mail'))->with('success', $message);
    }
}
