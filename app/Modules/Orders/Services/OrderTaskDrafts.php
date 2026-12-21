<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Jobs\PrepareOrderTaskDraft;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Models\OrderTaskDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderTaskDrafts
{
    public function request(OrderTask $task, ?int $actorId = null, bool $regenerate = false): OrderTaskDraft
    {
        return DB::transaction(function () use ($task, $actorId, $regenerate) {
            $order = LegalOrder::whereKey($task->legal_order_id)->lockForUpdate()->firstOrFail();
            $task = OrderTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            abort_unless($task->legal_order_id === $order->id, 404);
            abort_if(in_array($order->status, ['completed', 'cancelled'], true) || in_array($task->status, ['completed', 'cancelled'], true), 422, 'Zadanie jest już zamknięte.');
            $draft = $task->draft()->first();
            if ($draft && ((in_array($draft->status, ['queued', 'running'], true) && $draft->updated_at->gt(now()->subMinutes(10))) || ($draft->status === 'ready' && ! $regenerate))) {
                return $draft;
            }
            $source = $order->messages()->where('direction', 'incoming');
            if (preg_match('/^message:(\d+):/', $task->source_key ?? '', $matches)) {
                $source->whereKey((int) $matches[1]);
            }
            $draft ??= new OrderTaskDraft(['legal_order_task_id' => $task->id]);
            $draft->fill(['status' => 'queued', 'request_token' => (string) Str::uuid(), 'requested_by' => $actorId,
                'source_message_id' => $source->latest('id')->value('id')]);
            $draft->save();
            PrepareOrderTaskDraft::dispatch($draft->id, $draft->request_token)->afterCommit();

            return $draft;
        });
    }
}
