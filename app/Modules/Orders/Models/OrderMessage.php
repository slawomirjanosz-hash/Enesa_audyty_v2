<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderMessage extends Model
{
    protected $table = 'legal_order_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'sent_at' => 'datetime', 'analysis_plan' => 'array'];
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
