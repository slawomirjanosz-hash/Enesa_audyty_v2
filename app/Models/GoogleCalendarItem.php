<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleCalendarItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean'];
}
