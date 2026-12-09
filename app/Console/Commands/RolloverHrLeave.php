<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\HrLeaveBalance;
use Illuminate\Console\Command;

class RolloverHrLeave extends Command
{
    protected $signature = 'hr:rollover-leave {--scheduled}';

    protected $description = 'Nalicz skonfigurowane roczne pule urlopowe bez nadpisywania ręcznych wpisów';

    public function handle(HrLeaveBalance $balance): int
    {
        if ($this->option('scheduled') && now('Europe/Warsaw')->hour !== 0) {
            return self::SUCCESS;
        }
        User::where('has_employment_contract', true)->where('is_active', true)->whereNotNull('annual_leave_days')
            ->eachById(fn (User $user) => $balance->ensureCurrentYear($user));
        $this->info('Pule urlopowe są aktualne. Wpisy ręczne pozostały zachowane.');

        return self::SUCCESS;
    }
}
