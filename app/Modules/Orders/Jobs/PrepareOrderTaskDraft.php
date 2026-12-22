<?php

namespace App\Modules\Orders\Jobs;

use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Models\OrderTaskDraft;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderDocumentEngine;
use App\Modules\Orders\Services\OrderDraftGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrepareOrderTaskDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public function __construct(public int $draftId, public string $requestToken)
    {
        $this->onQueue('orders');
    }

    private function allowed(OrderTaskDraft $draft): bool
    {
        $task = OrderTask::find($draft->legal_order_task_id);
        $order = $task?->order;
        $actor = User::find($draft->requested_by ?? $order?->owner_id);

        return $task && $order && $actor && $actor->is_active && CompanySettings::moduleIsEnabled('orders')
            && ! in_array($order->status, ['completed', 'cancelled'], true) && ! in_array($task->status, ['completed', 'cancelled'], true)
            && app(OrderAccess::class)->view($actor, $order)
            && (app(OrderAccess::class)->manage($actor, $order) || ($task->assigned_to === $actor->id && $task->status !== 'proposed'));
    }

    public function handle(OrderDraftGenerator $generator): void
    {
        $draft = DB::transaction(function () {
            $draft = OrderTaskDraft::whereKey($this->draftId)->lockForUpdate()->first();
            if (! $draft || $draft->request_token !== $this->requestToken || $draft->status !== 'queued') {
                return null;
            }
            if (! $this->allowed($draft)) {
                $draft->update(['status' => 'failed', 'summary' => 'Zadanie lub dostęp do zlecenia uległy zmianie. Sprawdź zadanie przed ponowieniem.']);

                return null;
            }
            $draft->update(['status' => 'running']);

            return $draft;
        });
        if (! $draft) {
            return;
        }
        $path = null;
        $disk = config('orders.document_disk', 'local');
        try {
            $data = $generator->generate($draft->task);
            $binary = $data['kind'] === 'document' ? true : null;
            DB::transaction(function () use ($draft, $data, $binary, $disk, &$path) {
                $current = OrderTaskDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
                if ($current->request_token !== $this->requestToken) {
                    return;
                }
                if (! $current->task) {
                    $current->update(['status' => 'failed', 'summary' => 'Zadanie zostało usunięte.']);

                    return;
                }
                $order = $current->task->order()->lockForUpdate()->firstOrFail();
                if (! $this->allowed($current)) {
                    $current->update(['status' => 'failed', 'summary' => 'Zadanie lub dostęp do zlecenia uległy zmianie.']);

                    return;
                }
                $document = null;
                $generated = null;
                if ($binary !== null) {
                    $generated = app(OrderDocumentEngine::class)->prepare($order, $data, $current->requested_by ?? $order->owner_id, $current->generated_document_id);
                    $binary = $generated['binary'];
                    $path = 'legal-orders/'.$order->id.'/drafts/'.Str::uuid().'.docx';
                    if (! Storage::disk($disk)->put($path, $binary)) {
                        throw new \RuntimeException('STORAGE_FAILURE');
                    }
                    $document = $order->documents()->create(['company_id' => $order->company_id, 'type' => 'upload',
                        'original_filename' => 'Projekt-'.($current->version + 1).'-'.Str::slug(mb_substr($data['title'], 0, 100)).'.docx',
                        'stored_path' => $path, 'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'size' => strlen($binary),
                        'uploaded_by' => $current->requested_by ?? $order->owner_id, 'storage_owner_id' => $order->owner_id,
                        'legal_stage' => 'draft', 'legal_version' => $current->version + 1, 'legal_disk' => $disk]);
                }
                $current->update(['status' => $document ? 'ready' : 'unsupported', 'title' => $data['title'], 'summary' => $data['summary'],
                    'recommended_actions' => $data['recommended_actions'] ?? [], 'content' => $data['content'] ?? null, 'missing_fields' => $data['missing_fields'],
                    'email_subject' => $data['email_subject'] ?? null, 'email_body' => $data['email_body'] ?? null,
                    'document_id' => $document?->id ?? $current->document_id, 'generated_document_id' => $generated['document']->id ?? $current->generated_document_id, 'version' => $current->version + ($document ? 1 : 0)]);
                OrderEvent::record($order, 'ai_draft', $document ? 'AI przygotowało roboczy projekt dokumentu do sprawdzenia. Brakujących danych: '.count($data['missing_fields']).'.' : 'AI przygotowało wskazówki dalszej obsługi i ocenę brakujących danych.', $current->requested_by);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk($disk)->delete($path);
            }
            OrderTaskDraft::whereKey($draft->id)->where('request_token', $this->requestToken)->update(['status' => 'failed',
                'summary' => 'Nie udało się przygotować projektu. Spróbuj ponownie lub wykonaj zadanie ręcznie.']);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        OrderTaskDraft::whereKey($this->draftId)->where('request_token', $this->requestToken)->whereIn('status', ['queued', 'running'])
            ->update(['status' => 'failed', 'summary' => 'Przygotowanie projektu zostało przerwane. Możesz spróbować ponownie.']);
    }
}
