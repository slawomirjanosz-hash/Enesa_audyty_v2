<?php

namespace App\Services;

use App\Models\HrAttendance;
use App\Models\HrAttendanceSchedule;
use App\Models\HrLeave;
use App\Models\User;
use App\Support\PolishWorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HrAttendanceService
{
    public const STATUSES = ['present' => 'Obecny', 'remote' => 'Praca zdalna', 'leave' => 'Urlop', 'sick' => 'Chorobowe', 'absent' => 'Nieobecny', 'day_off' => 'Dzień wolny'];

    public function suggestedHours(User $user, string $workDate): array
    {
        if ($user->attendance_last_started_at && $user->attendance_last_finished_at) {
            return ['started_at' => substr($user->attendance_last_started_at, 0, 5), 'finished_at' => substr($user->attendance_last_finished_at, 0, 5)];
        }
        $entry = HrAttendance::where('user_id', $user->id)->where('source', 'manual')->where('excluded_from_auto', false)
            ->whereIn('status', ['present', 'remote'])->whereNotNull('started_at')->whereNotNull('finished_at')
            ->orderByDesc('updated_at')->orderByDesc('id')->first(['started_at', 'finished_at']);
        if ($entry) {
            return ['started_at' => substr($entry->started_at, 0, 5), 'finished_at' => substr($entry->finished_at, 0, 5)];
        }
        $schedule = $user->attendanceSchedules()->whereDate('effective_from', '<=', $workDate)->latest('effective_from')->first();
        if ($schedule) {
            $start = CarbonImmutable::parse($workDate.' '.$schedule->start_time, 'Europe/Warsaw');

            return ['started_at' => $start->format('H:i'), 'finished_at' => $start->addMinutes($schedule->minutes())->format('H:i')];
        }

        return ['started_at' => '', 'finished_at' => ''];
    }

    public static function rules(): array
    {
        return [
            'attendance_settings_present' => ['sometimes', 'accepted'],
            'employment_fraction' => ['required_with:attendance_settings_present', 'in:full,half'],
            'attendance_mode' => ['required_with:attendance_settings_present', 'in:manual,automatic'],
            'attendance_start_time' => ['required_with:attendance_settings_present', 'date_format:H:i'],
            'attendance_effective_from' => ['required_with:attendance_settings_present', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ];
    }

    public function settings(User $user): array
    {
        $schedule = $user->attendanceSchedules->sortByDesc('effective_from')->first();

        return [
            'employment_fraction' => $schedule?->employment_fraction ?? 'full',
            'attendance_mode' => $schedule?->attendance_mode ?? 'manual',
            'attendance_start_time' => substr($schedule?->start_time ?? '08:00', 0, 5),
            // Editing an existing employee starts a new period, not a rewrite of old months.
            'attendance_effective_from' => $schedule && $schedule->effective_from->toDateString() > today('Europe/Warsaw')->toDateString() ? $schedule->effective_from->toDateString() : today('Europe/Warsaw')->toDateString(),
        ];
    }

    public function saveSettings(User $user, array $data): void
    {
        if (empty($data['attendance_settings_present'])) {
            return;
        }
        [$hour, $minute] = array_map('intval', explode(':', $data['attendance_start_time']));
        if ($hour * 60 + $minute + ($data['employment_fraction'] === 'half' ? 240 : 480) >= 1440) {
            throw ValidationException::withMessages(['attendance_start_time' => 'Godzina rozpoczęcia musi umożliwiać zakończenie 4 lub 8 godzin pracy w tym samym dniu.']);
        }
        abort_if($user->hasAnyRole(['client_admin', 'client_user']), 422, 'Ustawienia obecności dotyczą pracowników.');
        HrAttendanceSchedule::updateOrCreate(['user_id' => $user->id, 'effective_from' => $data['attendance_effective_from']], [
            'employment_fraction' => $data['employment_fraction'], 'attendance_mode' => $data['attendance_mode'], 'start_time' => $data['attendance_start_time'],
        ]);
        $user->unsetRelation('attendanceSchedules');
        DB::afterCommit(fn () => $this->syncUser($user));
    }

    public function syncUser(User $user): int
    {
        if (! $user->is_active || $user->hasAnyRole(['client_admin', 'client_user'])) {
            return 0;
        }
        $schedules = $user->attendanceSchedules()->orderBy('effective_from')->get();
        $today = CarbonImmutable::today('Europe/Warsaw');
        $count = 0;
        foreach ($schedules as $index => $schedule) {
            if ($schedule->attendance_mode !== 'automatic' || $schedule->effective_from->toDateString() > $today->toDateString()) {
                continue;
            }
            $start = CarbonImmutable::parse($schedule->effective_from->toDateString(), 'Europe/Warsaw');
            $next = $schedules->get($index + 1)?->effective_from;
            $end = $next ? CarbonImmutable::parse($next->toDateString(), 'Europe/Warsaw')->subDay()->min($today) : $today;
            $leaves = HrLeave::where('user_id', $user->id)->whereIn('approval_status', ['approved', 'recorded', 'legacy'])
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->orderByRaw("CASE WHEN type = 'sick_leave' THEN 0 ELSE 1 END")->get();
            $entries = HrAttendance::where('user_id', $user->id)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get()->keyBy(fn ($entry) => $entry->work_date->toDateString());
            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                $entry = $entries->get($date->toDateString());
                if ($entry && ($entry->source !== 'automatic' || $entry->excluded_from_auto)) {
                    continue;
                }
                if (PolishWorkingDays::label($date)) {
                    continue;
                }
                $leave = $leaves->first(fn ($leave) => $date->betweenIncluded($leave->start_date->toDateString(), $leave->end_date->toDateString()));
                $startTime = $date->setTimeFromTimeString($schedule->start_time);
                $values = [
                    'status' => $leave ? ($leave->type === 'sick_leave' ? 'sick' : 'leave') : 'present',
                    'started_at' => $leave ? null : $startTime->format('H:i:s'),
                    'finished_at' => $leave ? null : $startTime->addMinutes($schedule->minutes())->format('H:i:s'),
                    'source' => 'automatic', 'scheduled_minutes' => $schedule->minutes(), 'notes' => $leave ? HrLeave::TYPES[$leave->type] : null,
                ];
                if ($entry) {
                    if ($entry->fill($values)->isDirty()) {
                        // A concurrent manual correction must always win over the worker.
                        $count += HrAttendance::whereKey($entry->id)->where('source', 'automatic')->where('excluded_from_auto', false)->update($values);
                    }
                } else {
                    $count += HrAttendance::insertOrIgnore($values + ['user_id' => $user->id, 'work_date' => $date->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        return $count;
    }

    public function months(User $user): array
    {
        $first = collect([$user->attendanceSchedules()->min('effective_from'), HrAttendance::where('user_id', $user->id)->min('work_date')])->filter()->sort()->first();
        $start = CarbonImmutable::parse($first ?: today('Europe/Warsaw')->toDateString(), 'Europe/Warsaw')->startOfMonth();
        $end = CarbonImmutable::today('Europe/Warsaw')->startOfMonth();
        $months = [];
        for ($month = $start; $month->lte($end); $month = $month->addMonth()) {
            $months[] = $month->format('Y-m');
        }

        return array_reverse($months ?: [$end->format('Y-m')]);
    }

    public function sheet(User $user, string $month, ?Collection $allEntries = null, ?Collection $allSchedules = null): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Warsaw');
        $entries = ($allEntries ?? HrAttendance::where('user_id', $user->id)->whereBetween('work_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->get())->keyBy(fn ($entry) => $entry->work_date->toDateString());
        $schedules = $allSchedules ?? $user->attendanceSchedules()->orderByDesc('effective_from')->get();
        $rows = [];
        $work = $leaveMinutes = 0;
        for ($day = $start; $day->lte($start->endOfMonth()); $day = $day->addDay()) {
            $entry = $entries->get($day->toDateString());
            $schedule = $schedules->first(fn ($schedule) => $schedule->effective_from->toDateString() <= $day->toDateString());
            $minutes = 0;
            if ($entry && ! $entry->excluded_from_auto && in_array($entry->status, ['present', 'remote'], true) && $entry->started_at && $entry->finished_at) {
                $minutes = max(0, (int) $day->setTimeFromTimeString($entry->started_at)->diffInMinutes($day->setTimeFromTimeString($entry->finished_at), false));
                $work += $minutes;
            }
            if ($entry && ! $entry->excluded_from_auto && $entry->status === 'leave') {
                $leaveMinutes += $entry->scheduled_minutes ?? $schedule?->minutes() ?? 480;
            }
            $rows[] = ['date' => $day, 'entry' => $entry, 'minutes' => $minutes, 'off' => PolishWorkingDays::label($day), 'fraction' => $schedule?->employment_fraction ?? ($entry && ! $entry->excluded_from_auto ? 'full' : null)];
        }

        return ['month' => $start, 'rows' => $rows, 'work' => $work, 'leave' => $leaveMinutes];
    }
}
