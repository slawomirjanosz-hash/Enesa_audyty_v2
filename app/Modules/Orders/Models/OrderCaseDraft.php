<?php

namespace App\Modules\Orders\Models;

use App\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderCaseDraft extends Model
{
    protected $table = 'legal_case_drafts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['missing_fields' => 'array', 'recommended_actions' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class, 'legal_order_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
