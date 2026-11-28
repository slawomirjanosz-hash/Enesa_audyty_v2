<?php

namespace App\Console\Commands;

use App\Models\CompanySettings;
use App\Models\User;
use App\Services\HrAttendanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncHrAttendance extends Command
{
    protected $signature = 'hr:sync-attendance {--scheduled}';

    protected $description = 'Uzupełnia automatyczne listy obecności do bieżącego dnia.';

    public function handle(HrAttendanceService $attendance): int
    {
        if (! CompanySettings::moduleIsEnabled('hr')) {
            return self::SUCCESS;
        }
        $lock = Cache::lock('hr-attendance-sync', 300);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            if ($this->option('scheduled') && Cache::has('hr-attendance-synced')) {
                return self::SUCCESS;
            }
            $count = 0;
            User::where('is_active', true)->whereHas('attendanceSchedules', fn ($query) => $query->where('attendance_mode', 'automatic'))
                ->whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['client_admin', 'client_user']))
                ->chunkById(100, function ($users) use ($attendance, &$count) {
                    foreach ($users as $user) {
                        $count += $attendance->syncUser($user);
                    }
                });
            Cache::put('hr-attendance-synced', true, now()->addMinutes(5));
            $this->info('Uzupełniono wpisy obecności: '.$count);
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
