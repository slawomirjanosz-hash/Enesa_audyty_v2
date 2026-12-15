<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HrLeaveEntitlement extends Model
{
    protected $fillable = ['user_id', 'year', 'entitled_days', 'is_automatic', 'is_opening_balance'];

    protected $casts = ['is_opening_balance' => 'boolean', 'is_automatic' => 'boolean', 'year' => 'integer', 'entitled_days' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
