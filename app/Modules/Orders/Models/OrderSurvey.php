<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderSurvey extends Model
{
    protected $table = 'legal_order_surveys';

    protected $guarded = ['id'];

    protected $hidden = ['public_token', 'token_hash'];

    protected function casts(): array
    {
        return ['questions' => 'array', 'answers' => 'array', 'public_token' => 'encrypted', 'expires_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class, 'legal_order_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(OrderTask::class, 'legal_order_task_id');
    }

    public function available(): bool
    {
        return $this->status === 'published' && $this->expires_at?->isFuture() && $this->task && ! in_array($this->task->status, ['completed', 'cancelled'], true)
            && $this->task->legal_order_id === $this->legal_order_id && $this->order && ! in_array($this->order->status, ['completed', 'cancelled'], true);
    }

    public function publicUrl(): ?string
    {
        return $this->public_token ? route('orders.survey.public', ['token' => $this->public_token]) : null;
    }
}
