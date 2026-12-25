<?php

namespace App\Modules\Orders\Models;

use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use App\Modules\Orders\Services\MailConversationText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class OrderMessage extends Model
{
    protected $table = 'legal_order_messages';

    protected $guarded = ['id'];

    public function getConversationTextAttribute(): string
    {
        return app(MailConversationText::class)->extract($this->body ?? '', $this->subject ?? '');
    }

    public function scopeLatestPerOrder($query): void
    {
        $date = 'COALESCE(legal_order_messages.received_at, legal_order_messages.sent_at, legal_order_messages.created_at)';
        $newerDate = 'COALESCE(newer.received_at, newer.sent_at, newer.created_at)';
        $query->whereNotExists(function ($newer) use ($date, $newerDate) {
            $newer->selectRaw('1')->from('legal_order_messages as newer')->whereColumn('newer.legal_order_id', 'legal_order_messages.legal_order_id')
                ->whereRaw("($newerDate > $date OR ($newerDate = $date AND newer.id > legal_order_messages.id))");
        });
    }

    public function documentVersions(): BelongsToMany
    {
        return $this->belongsToMany(GeneratedDocumentVersion::class, 'order_message_document_versions', 'order_message_id', 'generated_document_version_id')->withPivot('requested_by');
    }

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'sent_at' => 'datetime', 'analysis_plan' => 'array', 'mail_content' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class, 'legal_order_id');
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(OrderMailbox::class, 'mailbox_id');
    }
}
