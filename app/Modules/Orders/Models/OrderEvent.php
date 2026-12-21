<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    protected $table = 'legal_order_events';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public static function record(LegalOrder $order, string $kind, string $description, ?int $user = null): self
    {
        return static::create(['legal_order_id' => $order->id, 'kind' => $kind, 'description' => $description, 'user_id' => $user]);
    }
}
