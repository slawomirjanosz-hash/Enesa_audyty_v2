<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMessage;
use Illuminate\Support\Facades\DB;

class OrderMailNormalizer
{
    public function incoming(array $data): array
    {
        $decoder = app(MailContent::class);
        $html = $data['html_body'] ?? null;
        $plain = array_key_exists('text_body', $data) ? $data['text_body'] : (filled($html) ? null : ($data['body'] ?? ''));
        $data['subject'] = mb_substr($decoder->header($decoder->rawSubject($data['raw_headers'] ?? null) ?? ($data['subject'] ?? '')), 0, 255);
        $data['body'] = $decoder->body($plain, $html);
        $data['mail_content'] = ['version' => MailContent::VERSION, 'text' => $plain, 'html' => $html];

        return $data;
    }

    public function repair(OrderMessage $message, ?array $source = null): bool
    {
        return DB::transaction(function () use ($message, $source) {
            $current = OrderMessage::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ($current->direction !== 'incoming') {
                return false;
            }
            $oldSubject = $current->subject;
            $oldBody = $current->body;
            $source ??= [];
            $subject = app(MailContent::class)->header(app(MailContent::class)->rawSubject($source['raw_headers'] ?? $current->raw_headers) ?? $oldSubject);
            $changes = ['subject' => mb_substr($subject, 0, 255)];
            $saved = $current->mail_content ?? [];
            if (array_key_exists('text_body', $source) || array_key_exists('html_body', $source)) {
                $normalized = $this->incoming($source + ['subject' => $oldSubject, 'body' => $oldBody]);
                $changes['body'] = $normalized['body'];
                $saved = $normalized['mail_content'] + $saved;
            }
            if ($changes['subject'] !== $oldSubject || ($changes['body'] ?? $oldBody) !== $oldBody) {
                $saved['previous_import'] ??= ['subject' => $oldSubject, 'body' => $oldBody];
            }
            if ($saved && $saved != ($current->mail_content ?? [])) {
                $changes['mail_content'] = $saved;
            }
            $current->fill($changes);
            if (! $current->isDirty()) {
                return false;
            }
            $current->save();
            // Only untouched, automatically copied fields can follow the source.
            if ($current->subject !== $oldSubject) {
                LegalOrder::whereKey($current->legal_order_id)->where('title', $oldSubject)->update(['title' => $current->subject]);
            }
            if ($current->body !== $oldBody) {
                LegalOrder::whereKey($current->legal_order_id)->where('description', $oldBody)->update(['description' => $current->body]);
            }

            return true;
        });
    }
}
