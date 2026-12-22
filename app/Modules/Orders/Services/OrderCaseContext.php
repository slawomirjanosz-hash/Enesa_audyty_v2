<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderSurvey;

class OrderCaseContext
{
    public function forDraft(LegalOrder $order): array
    {
        $query = $order->messages()->where(fn ($q) => $q->where('direction', 'incoming')->orWhere(fn ($out) => $out->where('direction', 'outgoing')->where('status', 'sent')));
        $total = (clone $query)->count();
        $messages = $query->orderByRaw('COALESCE(received_at, sent_at, created_at) desc')->orderByDesc('id')->limit(24)->get();
        $budget = 96000;
        $limited = $total > $messages->count();
        $selected = [];
        foreach ($messages as $message) {
            if ($budget <= 0) {
                $limited = true;
                break;
            }
            $body = mb_substr($message->body ?? '', 0, min(24000, $budget));
            $truncated = mb_strlen($body) < mb_strlen($message->body ?? '');
            $limited = $limited || $truncated;
            $budget -= mb_strlen($body);
            $selected[] = ['id' => $message->id, 'direction' => $message->direction,
                'date' => ($message->received_at ?? $message->sent_at ?? $message->created_at)?->toIso8601String(),
                'subject' => $message->subject, 'body' => $body, 'body_truncated' => $truncated];
        }

        return [
            'scope' => 'Wyłącznie ta sprawa. Wiadomości są w kolejności od najstarszej do najnowszej. Nowsza odpowiedź klienta uzupełnia lub koryguje wcześniejsze ustalenia. Wcześniejsze pytania kancelarii nie są dowodem braku danych po otrzymaniu odpowiedzi.',
            'context_limited' => $limited, 'attachments_read' => false,
            'order' => ['title' => $order->title, 'description' => mb_substr($order->description ?? '', 0, 15000), 'assessment' => mb_substr($order->assessment ?? '', 0, 8000)],
            'client_record' => ['note' => 'Kartoteka klienta; rola strony dokumentu musi wynikać z korespondencji.',
                'name' => $order->company->name, 'address' => $order->company->address, 'postcode' => $order->company->postcode, 'city' => $order->company->city, 'nip' => $order->company->nip],
            'messages' => array_reverse($selected),
            'completed_work' => $order->tasks()->where('status', 'completed')->latest('id')->limit(20)->get(['title', 'result'])->map(fn ($task) => ['title' => $task->title, 'result' => mb_substr($task->result ?? '', 0, 3000)])->all(),
        ];
    }

    public function forOrder(LegalOrder $order): array
    {
        return [
            'scope' => 'Wyłącznie to zlecenie. Kontekst jest ograniczony: do 16 wiadomości, 25 zadań, 20 zdarzeń i 20 dokumentów. Treści załączników nie odczytano; nazwa pliku nie potwierdza jego zawartości.',
            'order' => ['title' => $order->title, 'description' => mb_substr($order->description ?? '', 0, 10000), 'assessment' => mb_substr($order->assessment ?? '', 0, 8000), 'status' => $order->status],
            'client' => ['name' => $order->company->name, 'address' => $order->company->address, 'nip' => $order->company->nip],
            'messages' => $order->messages()->whereIn('status', ['received', 'sent'])->latest('id')->limit(16)->get()->map(fn ($m) => ['id' => $m->id, 'direction' => $m->direction, 'sender' => $m->sender, 'received_at' => $m->received_at?->toIso8601String(), 'subject' => $m->subject, 'body' => mb_substr($m->body, 0, 5000)])->all(),
            'tasks' => $order->tasks()->where(fn ($q) => $q->whereNull('source_key')->orWhere('source_key', 'not like', '%:review'))->latest('id')->limit(25)->get(['title', 'description', 'status', 'result'])->map(fn ($t) => ['title' => $t->title, 'description' => mb_substr($t->description ?? '', 0, 1500), 'status' => $t->status, 'result' => mb_substr($t->result ?? '', 0, 1500)])->all(),
            'history' => $order->events()->latest('id')->limit(20)->get()->map(fn ($e) => ['date' => $e->created_at->toIso8601String(), 'description' => mb_substr($e->description, 0, 1500)])->all(),
            'proceedings' => $order->proceedings()->latest('id')->limit(5)->get(['court', 'signature', 'type', 'notes'])->toArray(),
            'survey_answers' => OrderSurvey::where('legal_order_id', $order->id)->whereNotNull('submitted_at')->latest('id')->limit(3)->get()->map(fn ($s) => ['title' => $s->title, 'answers' => collect($s->questions)->map(fn ($q) => ['question' => $q['label'], 'answer' => mb_substr((string) ($s->answers[$q['id']] ?? ''), 0, 1200), 'answer_truncated' => mb_strlen((string) ($s->answers[$q['id']] ?? '')) > 1200])->all()])->all(),
            'documents' => $order->documents()->withoutGlobalScope('legal_order_private')->latest('id')->limit(20)->get(['original_filename', 'legal_stage', 'legal_version'])->toArray(),
        ];
    }
}
