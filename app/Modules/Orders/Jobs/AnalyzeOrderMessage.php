<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\OrderAnalyzer;
use App\Modules\Orders\Services\OrderCaseDrafts;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnalyzeOrderMessage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public int $timeout = 90;

    public int $uniqueFor = 180;

    public function __construct(public int $messageId)
    {
        $this->onQueue('orders');
    }

    public function uniqueId(): string
    {
        return 'order-analysis-'.$this->messageId;
    }

    public function handle(OrderAnalyzer $analyzer): void
    {
        $message = OrderMessage::with('order')->find($this->messageId);
        if (! CompanySettings::moduleIsEnabled('orders') || ! $message?->order || $message->analysis_status === 'done' || in_array($message->order->status, ['completed', 'cancelled'], true)) {
            return;
        }
        $sourceOrderId = $message->legal_order_id;
        try {
            $data = $analyzer->analyze($message);
        } catch (\Throwable $e) {
            $message->update(['analysis_status' => 'manual', 'analysis_summary' => $e instanceof \JsonException || $e instanceof ValidationException
                ? 'AI zwróciło nieprawidłowy wynik. Możesz ponowić analizę.' : 'Analiza AI jest chwilowo niedostępna. Możesz pracować ręcznie lub ponowić próbę.']);

            return;
        }
        DB::transaction(function () use ($message, $data, $sourceOrderId) {
            $order = LegalOrder::whereKey($sourceOrderId)->lockForUpdate()->first();
            if (! $order || in_array($order->status, ['completed', 'cancelled'], true)) {
                return;
            }
            $current = OrderMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ($current->legal_order_id !== $order->id || $current->analysis_status === 'done') {
                return;
            }
            // Propozycje są wyłącznie krótką listą. AI nigdy nie zapisuje OrderTask.
            $plan = array_intersect_key($data, array_flip(['missing_fields', 'next_steps', 'email_subject', 'email_body', 'warnings', 'document_requested']));
            $plan['next_steps'] = array_slice($plan['next_steps'] ?? [], 0, 5);
            $current->update(['analysis_status' => 'done', 'analysis_summary' => $data['summary'], 'analysis_plan' => $plan]);
            OrderEvent::record($order, 'analysis', 'AI przeanalizowało korespondencję i przygotowało wskazówki. Nie utworzono dodatkowych zadań.');
            if (($data['document_requested'] ?? false) && ! count($data['missing_fields'] ?? [])) {
                app(OrderCaseDrafts::class)->request($order, null, $current->id);
            }
        });
    }

    public function failed(?\Throwable $exception): void
    {
        OrderMessage::whereKey($this->messageId)->where('analysis_status', 'pending')->update(['analysis_status' => 'manual', 'analysis_summary' => 'Analiza została przerwana. Możesz ponowić próbę.']);
    }
}
