<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderTime extends Model
{
    protected $table = 'legal_order_times';

    protected $guarded = ['id'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(LegalOrder::class, 'legal_order_id');
    }

    protected function casts(): array
    {
        return ['work_date' => 'date', 'minutes' => 'integer', 'hourly_rate_cents' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(OrderTask::class, 'legal_order_task_id')->withTrashed();
    }
}
