<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DictationRecording extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['audio', 'transcript'];

    protected function casts(): array
    {
        return ['audio' => 'encrypted', 'transcript' => 'encrypted', 'expires_at' => 'datetime'];
    }
}
