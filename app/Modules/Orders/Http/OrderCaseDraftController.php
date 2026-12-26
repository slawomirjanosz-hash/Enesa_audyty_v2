<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderCaseDrafts;
use App\Modules\Orders\Services\OrderReplyComposer;
use App\Modules\Orders\Services\OrderTemplateDrafts;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderCaseDraftController extends Controller
{
    public function store(Request $r, LegalOrder $order)
    {
        $access = app(OrderAccess::class);
        $access->authorize($r->user(), $order);
        abort_unless($access->manage($r->user(), $order), 403);
        $ai = OrderAiSetting::configured();
        if (! $ai->enabled || ! $ai->ready()) {
            throw ValidationException::withMessages(['ai' => 'Włącz skonfigurowane AI w ustawieniach poczty.']);
        }
        $r->validate(['regenerate' => 'nullable|boolean', 'template_version_id' => 'nullable|integer']);
        $templateVersion = $r->filled('template_version_id') ? (int) $r->input('template_version_id') : null;
        if ($templateVersion !== null && ! app(OrderTemplateDrafts::class)->available()->contains(fn ($t) => $t->versions->first()->id === $templateVersion)) {
            throw ValidationException::withMessages(['template_version_id' => 'Wybierz dostępny szablon kancelarii.']);
        }
        app(OrderCaseDrafts::class)->request($order, $r->user()->id, null, $r->boolean('regenerate'), $templateVersion);

        return redirect()->route('orders.show', $order)->with('success', 'AI przygotowuje jeden projekt dokumentu dla tego zlecenia.');
    }

    public function status(Request $r, LegalOrder $order)
    {
        $access = app(OrderAccess::class);
        $access->authorize($r->user(), $order);
        $order->load(['messages.mailbox', 'caseDraft.document']);
        $latest = app(OrderReplyComposer::class)->latestIncoming($order);
        $pending = $latest?->analysis_status === 'pending' || in_array($order->caseDraft?->status, ['queued', 'running'], true);
        $ai = OrderAiSetting::configured();

        $replyData = app(OrderReplyComposer::class)->viewData($r->user(), $order);

        return response()->json(['reply_html' => view('orders.reply-composer', $replyData)->render(), 'status' => $pending ? 'pending' : 'done', 'html' => view('orders.case-assistant', [
            'order' => $order, 'canManage' => $access->manage($r->user(), $order), 'closed' => in_array($order->status, ['completed', 'cancelled'], true),
            'aiAvailable' => $ai->enabled && $ai->ready(),
        ])->render()])->header('Cache-Control', 'private, no-store');
    }
}
