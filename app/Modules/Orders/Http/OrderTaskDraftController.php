<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderTaskDrafts;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderTaskDraftController extends Controller
{
    public function show(Request $request, LegalOrder $order, OrderTask $task)
    {
        $access = app(OrderAccess::class);
        $access->authorize($request->user(), $order);
        abort_unless($task->legal_order_id === $order->id, 404);
        $task->load(['draft.document', 'draft.sourceMessage.mailbox']);
        $ai = OrderAiSetting::configured();
        $canManage = $access->manage($request->user(), $order);

        return response()->json(['status' => $task->draft?->status ?? 'absent', 'html' => view('orders.task-draft', [
            'task' => $task, 'order' => $order, 'closed' => in_array($order->status, ['completed', 'cancelled'], true),
            'canManage' => $canManage, 'canPrepare' => $canManage || ($task->assigned_to === $request->user()->id && $task->status !== 'proposed'),
            'aiAvailable' => $ai->enabled && $ai->ready(),
        ])->render()])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, LegalOrder $order, OrderTask $task)
    {
        $access = app(OrderAccess::class);
        $access->authorize($request->user(), $order);
        abort_unless($task->legal_order_id === $order->id, 404);
        abort_unless($access->manage($request->user(), $order) || ($task->assigned_to === $request->user()->id && $task->status !== 'proposed'), 403);
        $request->validate(['regenerate' => 'nullable|boolean']);
        $settings = OrderAiSetting::configured();
        if (! $settings->enabled || ! $settings->ready()) {
            throw ValidationException::withMessages(['ai' => 'Aby przygotować projekt, włącz skonfigurowaną analizę AI w ustawieniach poczty.']);
        }
        app(OrderTaskDrafts::class)->request($task, $request->user()->id, $request->boolean('regenerate'));

        return redirect()->route('orders.show', $order)->withFragment('task-'.$task->id)->with('success', 'Przygotowanie projektu zlecone. Wynik pojawi się przy zadaniu; odśwież stronę za chwilę.');
    }
}
