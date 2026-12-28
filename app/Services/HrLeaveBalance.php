<?php

namespace App\Services;

use App\Models\HrLeaveEntitlement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HrLeaveBalance
{
    public function ensureCurrentYear(User $user): void
    {
        if (! $user->has_employment_contract || ! $user->is_active || $user->trashed() || $user->annual_leave_days === null || $user->hasAnyRole(['client_admin', 'client_user'])) {
            return;
        }
        $year = now('Europe/Warsaw')->year;
        $startYear = (int) ($user->annual_leave_effective_year ?? $year);
        if ($startYear > $year) {
            return;
        }
        $years = $user->relationLoaded('leaveEntitlements')
            ? $user->leaveEntitlements->pluck('year')->all()
            : $user->leaveEntitlements()->whereBetween('year', [$startYear, $year])->pluck('year')->all();
        if (array_diff(range($startYear, $year), $years) === []) {
            return;
        }
        DB::transaction(function () use ($user, $year) {
            $locked = User::lockForUpdate()->find($user->id);
            if (! $locked || ! $locked->has_employment_contract || ! $locked->is_active || $locked->annual_leave_days === null || $locked->hasAnyRole(['client_admin', 'client_user'])) {
                return;
            }
            $start = (int) ($locked->annual_leave_effective_year ?? $year);
            for ($y = $start; $y <= $year; $y++) {
                HrLeaveEntitlement::firstOrCreate(['user_id' => $locked->id, 'year' => $y],
                    ['entitled_days' => $locked->annual_leave_days, 'is_automatic' => true]);
            }
        });
    }

    public function balance(User $user, int $year): array
    {
        $year = max(2020, min(2100, $year));
        if ($year <= now('Europe/Warsaw')->year) {
            $this->ensureCurrentYear($user);
        }
        $rows = $user->leaveEntitlements()->where('year', '<=', $year)->orderBy('year')->get()->keyBy('year');
        $effective = $user->annual_leave_days === null ? null : (int) ($user->annual_leave_effective_year ?? now('Europe/Warsaw')->year);
        $start = (int) ($rows->keys()->first() ?? $year);
        if ($effective !== null && $effective <= $year) {
            $start = min($start, $effective);
        }
        $usedByYear = [];
        foreach ($user->hrLeaves()->whereIn('approval_status', ['legacy', 'approved'])->whereIn('type', ['annual', 'on_demand'])
            ->whereDate('start_date', '<=', $year.'-12-31')->whereDate('end_date', '>=', $start.'-01-01')->get() as $leave) {
            $date = $leave->start_date->copy()->max(Carbon::create($start, 1, 1)->startOfDay());
            $end = $leave->end_date->copy()->min(Carbon::create($year, 12, 31)->startOfDay());
            while ($date->lte($end)) {
                if ($leave->include_weekends || $date->isWeekday()) {
                    $usedByYear[$date->year] = ($usedByYear[$date->year] ?? 0) + 1;
                }
                $date->addDay();
            }
        }
        $remaining = $annual = $carried = $used = 0;
        for ($y = $start; $y <= $year; $y++) {
            $carried = $rows->get($y)?->is_opening_balance ? 0 : max(0, $remaining);
            $annual = (int) ($rows->get($y)?->entitled_days
                ?? ($user->has_employment_contract && $effective !== null && $y >= $effective ? $user->annual_leave_days : 0));
            $used = $usedByYear[$y] ?? 0;
            $remaining = $carried + $annual - $used;
        }

        return ['entitled' => $annual + $carried, 'annual' => $annual, 'carried' => $carried,
            'used' => $used, 'remaining' => $remaining, 'annual_configured' => $user->annual_leave_days !== null];
    }
}
