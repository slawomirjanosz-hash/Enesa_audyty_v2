<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Rules\SafeDocumentUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderInbox
{
    public function accepted(OrderMailbox $box, string $sender): bool
    {
        return $box->senderRules()->where('enabled', true)->where('sender_email', mb_strtolower(trim($sender)))->exists();
    }

    private function ids(?string $value): array
    {
        preg_match_all('/<([^<>]+)>/', $value ?? '', $m);

        return $m[1];
    }

    public function ingest(OrderMailbox $box, array $data): ?OrderMessage
    {
        $sender = mb_strtolower(trim($data['sender']));
        if (! $box->includesDate($data['received_at'] ?? now()) || ! $this->accepted($box, $sender)) {
            return null;
        }
        $files = [];
        $diskName = config('orders.document_disk', 'local');
        try {
            return DB::transaction(function () use ($box, $data, $sender, &$files, $diskName) {
                $currentBox = OrderMailbox::whereKey($box->id)->lockForUpdate()->firstOrFail();
                if (! $currentBox->includesDate($data['received_at'] ?? now())) {
                    return null;
                }
                if ($existing = OrderMessage::where('mailbox_id', $box->id)->where('source_key', $data['source_key'])->first()) {
                    app(OrderMailNormalizer::class)->repair($existing, $data);

                    return $existing->refresh();
                }
                $data = app(OrderMailNormalizer::class)->incoming($data);
                $rule = $box->senderRules()->where('enabled', true)->where('sender_email', $sender)->firstOrFail();
                abort_unless($rule->owner && $rule->owner->is_active && app(OrderAccess::class)->allowed($rule->owner), 422, 'Opiekun reguły nie ma dostępu do zleceń.');
                $ids = $this->ids($data['references'] ?? null);
                $related = OrderMessage::where('mailbox_id', $box->id)->whereHas('order', fn ($q) => $q->where('company_id', $rule->company_id))->whereIn('message_id', $ids)->orderBy('id')->first();
                if (! $related && ! empty($data['message_id'])) {
                    $related = OrderMessage::where('mailbox_id', $box->id)->whereHas('order', fn ($q) => $q->where('company_id', $rule->company_id))->get()->first(fn ($m) => in_array($data['message_id'], $this->ids($m->references), true) || count(array_intersect($ids, $this->ids($m->references))) > 0);
                }
                $new = ! $related;
                $order = $related?->order ?? LegalOrder::create(['title' => $data['subject'] ?: 'Nowe zlecenie z poczty', 'description' => $data['body'],
                    'company_id' => $rule->company_id, 'owner_id' => $rule->owner_id, 'status' => 'new', 'hourly_rate_cents' => $rule->hourly_rate_cents]);
                $message = OrderMessage::create([
                    'legal_order_id' => $order->id, 'mailbox_id' => $box->id, 'source_key' => $data['source_key'], 'message_id' => $data['message_id'] ?? null,
                    'references' => $data['references'] ?? null, 'sender' => $sender, 'recipient' => $box->email, 'subject' => $data['subject'],
                    'body' => $data['body'], 'raw_headers' => $data['raw_headers'] ?? null, 'mail_content' => $data['mail_content'], 'received_at' => $data['received_at'] ?? now(),
                ]);
                $attachments = $data['attachments'] ?? [];
                if (count($attachments) > 30 || array_sum(array_map(fn ($a) => strlen($a['content']), $attachments)) > 50 * 1024 * 1024) {
                    throw new \RuntimeException('MAIL_SIZE_LIMIT');
                }
                foreach ($attachments as $a) {
                    if (strlen($a['content']) > 25 * 1024 * 1024) {
                        throw new \RuntimeException('MAIL_SIZE_LIMIT');
                    }
                    try {
                        app(SafeDocumentUpload::class)->validateAttachment($a['name'], $a['content']);
                    } catch (ValidationException $exception) {
                        OrderEvent::record($order, 'attachment_rejected', 'Pominięto podejrzany załącznik: '.mb_substr($a['name'], 0, 240).'. Oryginał pozostaje w skrzynce pocztowej.');

                        continue;
                    }
                    $path = 'legal-orders/'.$order->id.'/'.Str::uuid();
                    $files[] = $path;
                    if (! Storage::disk($diskName)->put($path, $a['content'])) {
                        throw new \RuntimeException('STORAGE_FAILURE');
                    }
                    $order->documents()->create(['company_id' => $order->company_id, 'type' => 'upload', 'original_filename' => mb_substr(basename(str_replace('\\', '/', $a['name'])), 0, 240),
                        'stored_path' => $path, 'mime_type' => 'application/octet-stream', 'size' => strlen($a['content']), 'uploaded_by' => $rule->owner_id, 'storage_owner_id' => $rule->owner_id, 'legal_stage' => 'source', 'legal_version' => 1, 'legal_disk' => $diskName]);
                }
                if ($new) {
                    OrderEvent::record($order, 'created', 'Automatycznie utworzono zlecenie z wiadomości od '.$sender.'.');

                }
                OrderEvent::record($order, 'message', 'Odebrano wiadomość: '.$message->subject.'.');
                AnalyzeOrderMessage::dispatch($message->id)->afterCommit();

                return $message;
            }, 3);
        } catch (\Throwable $e) {
            foreach ($files as $path) {
                Storage::disk($diskName)->delete($path);
            } throw $e;
        }
    }

    public function sync(OrderMailbox $box): void
    {
        foreach (app(MailProvider::class)->receive($box) as $data) {
            if (! OrderMailbox::whereKey($box->id)->exists()) {
                return;
            }
            $this->ingest($box, $data);
        }
        $box->update(['synced_at' => now(), 'sync_status' => 'Pobrano poprawnie']);
    }
}
