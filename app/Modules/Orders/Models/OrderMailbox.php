<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OrderMailbox extends Model
{
    use SoftDeletes;

    protected $table = 'legal_mailboxes';

    protected $guarded = ['id'];

    protected $hidden = ['username', 'password'];

    protected function casts(): array
    {
        return ['username' => 'encrypted', 'password' => 'encrypted', 'enabled' => 'boolean', 'synced_at' => 'datetime'];
    }

    public function senderRules(): HasMany
    {
        return $this->hasMany(OrderSenderRule::class, 'mailbox_id');
    }
}
