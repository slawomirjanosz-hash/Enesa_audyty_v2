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

    public static function configured(): self
    {
        $setting = static::current();
        $setting->provider = config('orders.ai.provider', 'anthropic');
        $setting->model = config('orders.ai.model');
        $setting->api_key = config('orders.ai.api_key') ?: ($setting->provider === 'anthropic' ? config('services.anthropic.key') : null);

        return $setting;
    }

    public function ready(): bool
    {
        return in_array($this->provider, ['anthropic', 'openai'], true) && filled($this->model) && filled($this->api_key);
    }

    public static function current(): self
    {
        return static::find(1) ?? new self(['id' => 1, 'provider' => 'anthropic', 'enabled' => false]);
    }
}
