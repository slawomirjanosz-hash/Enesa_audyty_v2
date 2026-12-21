<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Services\OrderAnalyzer;
use App\Modules\Orders\Services\OrderTaskDrafts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class AnalyzeOrderMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $messageId)
    {
        $this->onQueue('orders');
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
        try {
            $data = $analyzer->analyze($message);
        } catch (\Throwable $e) {
            $message->update(['analysis_status' => 'manual', 'analysis_summary' => 'Analiza niedostępna. Oceń wiadomość i utwórz lub popraw zadania ręcznie.']);

            return;
        }
        DB::transaction(function () use ($message, $data) {
            $message = OrderMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ($message->analysis_status === 'done') {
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
                $createdTask = OrderTask::firstOrCreate(['source_key' => 'message:'.$message->id.':ai:'.$i], $task + ['legal_order_id' => $order->id, 'assigned_to' => $order->owner_id, 'status' => 'proposed']);
                if ($prepareDocument && $createdTask->wasRecentlyCreated) {
                    app(OrderTaskDrafts::class)->request($createdTask);
                }
            }
            if (count($data['tasks'])) {
                OrderTask::where('source_key', 'message:'.$message->id.':review')->where('status', 'proposed')->delete();
            }
            $message->update(['analysis_status' => 'done', 'analysis_summary' => $data['summary']]);
            OrderEvent::record($order, 'analysis', 'AI przygotowało analizę i '.count($data['tasks']).' propozycji zadań do zatwierdzenia.');
        });
    }
}
