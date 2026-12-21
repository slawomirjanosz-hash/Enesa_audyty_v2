<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Services\OrderAnalyzer;
use App\Modules\Orders\Services\OrderTaskDrafts;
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

    public function __construct(public int $messageId)
    {
        $this->onQueue('orders');
    }

    public int $uniqueFor = 180;

    public function uniqueId(): string
    {
        return 'order-analysis-'.$this->messageId;
    }

    public function handle(OrderAnalyzer $analyzer): void
    {
        if (! CompanySettings::moduleIsEnabled('orders')) {
            return;
        }
        $message = OrderMessage::findOrFail($this->messageId);
        if ($message->analysis_status === 'done') {
            return;
        }
        $sourceOrderId = $message->legal_order_id;
        try {
            $data = $analyzer->analyze($message);
        } catch (\Throwable $e) {
            $message->update(['analysis_status' => 'manual', 'analysis_summary' => $e instanceof \JsonException || $e instanceof ValidationException
                ? 'AI zwróciło wynik w nieprawidłowym formacie. Ponów analizę przyciskiem poniżej. Żaden mail nie został wysłany.'
                : 'Nie udało się uzyskać kompletnej odpowiedzi AI. Ponów analizę przyciskiem poniżej. Możesz również obsłużyć zlecenie ręcznie.']);

            return;
        }
        DB::transaction(function () use ($message, $data, $sourceOrderId) {
            $message = OrderMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ($message->legal_order_id !== $sourceOrderId || $message->analysis_status === 'done') {
                return;
            }
            $order = LegalOrder::whereKey($message->legal_order_id)->lockForUpdate()->firstOrFail();
            if (in_array($order->status, ['completed', 'cancelled'], true)) {
                $message->update(['analysis_status' => 'manual', 'analysis_summary' => 'Nowa korespondencja w zamkniętym zleceniu wymaga oceny prowadzącego.']);

                return;
            }
            foreach ($data['tasks'] as $i => $task) {
                $prepareDocument = $task['document_requested'] ?? false;
                unset($task['document_requested']);
                $key = 'message:'.$message->id.':ai:'.hash('sha256', mb_strtolower(trim($task['title'])));
                $createdTask = OrderTask::withTrashed()->where('legal_order_id', $order->id)->get()->first(fn ($existing) => ($existing->trashed() || ! str_ends_with($existing->source_key ?? '', ':review')) && mb_strtolower(trim($existing->title)) === mb_strtolower(trim($task['title'])))
                    ?? OrderTask::withTrashed()->firstOrCreate(['source_key' => $key], $task + ['legal_order_id' => $order->id, 'assigned_to' => $order->owner_id, 'status' => 'proposed']);
                if ($prepareDocument && ! $createdTask->trashed() && $createdTask->wasRecentlyCreated) {
                    app(OrderTaskDrafts::class)->request($createdTask);
                }
            }
            if (count($data['tasks'])) {
                OrderTask::where('source_key', 'message:'.$message->id.':review')->where('status', 'proposed')->delete();
            }
            $message->update(['analysis_status' => 'done', 'analysis_summary' => $data['summary'], 'analysis_plan' => array_intersect_key($data, array_flip(['missing_fields', 'next_steps', 'email_subject', 'email_body', 'warnings']))]);
            OrderEvent::record($order, 'analysis', 'AI przygotowało analizę i '.count($data['tasks']).' propozycji zadań do zatwierdzenia.');
        });
    }

    public function failed(?\Throwable $exception): void
    {
        OrderMessage::whereKey($this->messageId)->where('analysis_status', 'pending')->update(['analysis_status' => 'manual',
            'analysis_summary' => 'Analiza została przerwana. Możesz ponowić próbę lub obsłużyć zlecenie ręcznie.']);
    }
}
