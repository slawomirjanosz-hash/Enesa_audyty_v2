<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HrAttendanceSchedule extends Model
{
    protected $fillable = ['user_id', 'effective_from', 'employment_fraction', 'attendance_mode', 'start_time'];

    protected $casts = ['effective_from' => 'date'];

    public function minutes(): int
    {
        return $this->employment_fraction === 'half' ? 240 : 480;
    }
}
