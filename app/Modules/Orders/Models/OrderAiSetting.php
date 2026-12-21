<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

class OrderAiSetting extends Model
{
    protected $table = 'legal_ai_settings';

    protected $guarded = [];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'enabled' => 'boolean'];
    }

    public static function current(): self
    {
        return static::find(1) ?? new self(['id' => 1, 'provider' => 'anthropic', 'enabled' => false]);
    }
}
