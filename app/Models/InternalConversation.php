<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InternalConversation extends Model
{
    protected $guarded = [];

    public function messages(): HasMany
    {
        return $this->hasMany(InternalMessage::class, 'conversation_id');
    }

    public function otherId(User $user): int
    {
        return (int) ($this->first_user_id == $user->id ? $this->second_user_id : $this->first_user_id);
    }
}
