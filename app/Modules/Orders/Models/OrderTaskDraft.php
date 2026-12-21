<?php

namespace App\Modules\Orders\Models;

use App\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderTaskDraft extends Model
{
    protected $table = 'legal_task_drafts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['missing_fields' => 'array', 'recommended_actions' => 'array'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(OrderTask::class, 'legal_order_task_id');
    }

    public function sourceMessage(): BelongsTo
    {
        return $this->belongsTo(OrderMessage::class, 'source_message_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
