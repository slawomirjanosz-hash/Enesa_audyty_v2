<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderTaskDraft;

class OrderReplyComposer
{
    public function latestIncoming(LegalOrder $order): ?OrderMessage
    {
        if ($order->relationLoaded('messages')) {
            return $order->messages->where('direction', 'incoming')->sortByDesc(fn ($m) => [($m->received_at ?? $m->created_at)?->timestamp ?? 0, $m->id])->first();
        }

        return $order->messages()->where('direction', 'incoming')->with('mailbox')
            ->orderByRaw('COALESCE(received_at, created_at) desc')->orderByDesc('id')->first();
    }

    public function forOrder(LegalOrder $order): ?array
    {
        $source = $this->latestIncoming($order);
        if (! $source) {
            return null;
        }
        $caseDraft = $order->caseDraft;
        $body = null;
        $subject = null;
        if ($caseDraft && $caseDraft->source_message_id === $source->id && in_array($caseDraft->status, ['ready', 'unsupported'], true)) {
            // A completed document review may explicitly clear an older list of questions.
            $body = $caseDraft->email_body;
            $subject = $caseDraft->email_subject;
        } else {
            if ($source->analysis_status === 'done') {
                $body = $source->analysis_plan['email_body'] ?? null;
                $subject = $source->analysis_plan['email_subject'] ?? null;
            }
            $taskDraft = OrderTaskDraft::where('source_message_id', $source->id)->whereHas('task', fn ($q) => $q->where('legal_order_id', $order->id))
                ->whereIn('status', ['ready', 'unsupported'])->whereNotNull('email_body')->latest('updated_at')->first();
            if ($taskDraft && (! filled($body) || $taskDraft->updated_at->gt($source->updated_at))) {
                $body = $taskDraft->email_body;
                $subject = $taskDraft->email_subject;
            }
        }
        if (! filled($body)) {
            return null;
        }
        $subject = filled($subject) ? $subject : 'Re: '.$source->subject;
        $revision = hash('sha256', json_encode([$order->id, $source->id, $source->sender, $source->mailbox_id, $source->body, $subject, $body], JSON_THROW_ON_ERROR));
        if ($this->hasReply($order, $source)) {
            return null;
        }

        return ['source' => $source, 'subject' => $subject, 'body' => $body, 'revision' => $revision];
    }

    public function sourceKey(OrderMessage $source, string $revision): string
    {
        return 'ai-reply:'.$source->id.':'.$revision;
    }

    private function hasReply(LegalOrder $order, OrderMessage $source): bool
    {
        return $order->messages()->where('direction', 'outgoing')->where('mailbox_id', $source->mailbox_id)->where('id', '>', $source->id)
            ->where('recipient', $source->sender)->get(['references', 'source_key'])->contains(function ($reply) use ($source) {
                if (str_starts_with($reply->source_key, 'ai-reply:'.$source->id.':')) {
                    return true;
                }
                preg_match_all('/<([^<>]+)>/', $reply->references ?? '', $ids);

                return filled($source->message_id) && in_array($source->message_id, $ids[1], true);
            });
    }

    public function blockedReason(User $actor, LegalOrder $order, ?array $draft): ?string
    {
        if (! app(OrderAccess::class)->manage($actor, $order)) {
            return 'Wysłanie odpowiedzi wymaga prowadzącego sprawę lub uprawnienia do zarządzania sprawami.';
        }
        if (in_array($order->status, ['completed', 'cancelled'], true)) {
            return 'Sprawa jest zamknięta. Otwórz ją ponownie przed wysłaniem odpowiedzi.';
        }
        if (! $draft || ! $draft['source']->mailbox) {
            return 'Wiadomość nie jest powiązana z podłączoną skrzynką. Odpowiedz na mail odebrany przez system.';
        }
        if (! $draft['source']->mailbox->enabled) {
            return 'Skrzynka nadawcza jest wyłączona. Włącz ją w ustawieniach poczty przed wysłaniem.';
        }
        if (! config('orders.real_mail')) {
            return 'Wysyłka poczty jest wyłączona w tej instalacji. Skontaktuj się z administratorem.';
        }

        return null;
    }

    public function viewData(User $actor, LegalOrder $order): array
    {
        $draft = $this->forOrder($order);
        $blocked = $draft ? $this->blockedReason($actor, $order, $draft) : null;

        return ['order' => $order, 'replyDraft' => $draft, 'replyBlocked' => $blocked,
            'replyViewRevision' => hash('sha256', json_encode([$draft['revision'] ?? null, $blocked], JSON_THROW_ON_ERROR))];
    }
}
