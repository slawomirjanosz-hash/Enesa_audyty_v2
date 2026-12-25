<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Jobs\PrepareOrderCaseDraft;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderCaseDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderCaseDrafts
{
    public function request(LegalOrder $order, ?int $actorId = null, ?int $messageId = null, bool $regenerate = false, ?int $templateVersionId = null): OrderCaseDraft
    {
        return DB::transaction(function () use ($order, $actorId, $messageId, $regenerate, $templateVersionId) {
            $order = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($order->status, ['completed', 'cancelled'], true), 422);
            $draft = $order->caseDraft()->first();
            if ($draft && ((in_array($draft->status, ['queued', 'running'], true) && (! $messageId || $messageId === $draft->source_message_id) && $draft->updated_at->gt(now()->subMinutes(10))) || ($draft->status === 'ready' && ! $regenerate && (! $messageId || $messageId === $draft->source_message_id)))) {
                return $draft;
            }
            $draft ??= new OrderCaseDraft(['legal_order_id' => $order->id]);
            $draft->fill(['status' => 'queued', 'request_token' => (string) Str::uuid(), 'requested_by' => $actorId ?? $order->owner_id,
                'source_message_id' => $messageId ?? $order->messages()->where('direction', 'incoming')->latest('id')->value('id')]);
            $draft->save();
            $job = new PrepareOrderCaseDraft($draft->id, $draft->request_token);
            $job->templateVersionId = $templateVersionId;
            dispatch($job)->afterCommit();

            return $draft;
        });
    }
}
