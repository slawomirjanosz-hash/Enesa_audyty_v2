<?php

namespace App\Modules\Orders\Models;

use Carbon\Carbon;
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
        return ['username' => 'encrypted', 'password' => 'encrypted', 'enabled' => 'boolean', 'synced_at' => 'datetime', 'import_from' => 'date', 'import_until' => 'date'];
    }

    public function includesDate($date): bool
    {
        if (! $this->import_from) {
            return false;
        }
        $day = Carbon::parse($date)->timezone('Europe/Warsaw')->format('Y-m-d');

        return $day >= $this->import_from->format('Y-m-d') && (! $this->import_until || $day <= $this->import_until->format('Y-m-d'));
    }

    public function senderRules(): HasMany
    {
        return $this->hasMany(OrderSenderRule::class, 'mailbox_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OrderMessage::class, 'mailbox_id');
    }
}
