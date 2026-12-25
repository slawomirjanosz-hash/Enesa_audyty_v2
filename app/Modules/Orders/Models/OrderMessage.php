<?php

namespace App\Modules\Orders\Models;

use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class OrderMessage extends Model
{
    protected $table = 'legal_order_messages';

    protected $guarded = ['id'];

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
