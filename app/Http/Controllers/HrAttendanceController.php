<?php

namespace App\Http\Controllers;

use App\Models\HrAttendance;
use App\Models\User;
use App\Services\HrAttendanceService;
use App\Support\HrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HrAttendanceController extends Controller
{
    public function show(Request $request)
    {
        $data = $request->validate(['user_id' => ['nullable', 'integer'], 'month' => ['nullable', 'date_format:Y-m']]);
        $id = (int) ($data['user_id'] ?? $request->user()->id);
        abort_unless($id === $request->user()->id || HrAccess::canViewTeam($request->user()), 403);
        $employee = User::whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['client_admin', 'client_user']))->findOrFail($id);
        $service = app(HrAttendanceService::class);
        $months = $service->months($employee);
        $entries = HrAttendance::where('user_id', $employee->id)->get();
        $schedules = $employee->attendanceSchedules()->orderByDesc('effective_from')->get();
        $sheets = collect($request->boolean('print') && isset($data['month']) ? [$data['month']] : $months)
            ->map(fn ($month) => $service->sheet($employee, $month, $entries, $schedules));
        $canTeam = HrAccess::canViewTeam($request->user());
        $employees = $canTeam ? User::whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['client_admin', 'client_user']))->orderBy('name')->get() : collect([$employee]);
        $settings = $service->settings($employee);
        $settings = array_merge($settings, array_intersect_key($request->session()->getOldInput(), $settings));
        $defaultHours = $service->suggestedHours($employee, today('Europe/Warsaw')->toDateString());

        return view($request->boolean('print') ? 'hr.attendance.print' : 'hr.attendance.show', compact('employee', 'months', 'sheets', 'canTeam', 'employees', 'settings', 'defaultHours'));
    }

    public function updateSettings(Request $request, User $user): RedirectResponse
    {
        abort_unless(HrAccess::canManageSettings($request->user()), 403);
        $data = $request->validate(array_merge(HrAttendanceService::rules(), ['attendance_settings_present' => ['required', 'accepted']]));
        app(HrAttendanceService::class)->saveSettings($user, $data);

        return redirect()->route('hr.attendance.show', ['user_id' => $user->id])->with('success', 'Ustawienia etatu i listy obecności zostały zapisane.');
    }

    public function storeAttendance(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('attendance', ['user_id' => ['nullable', 'exists:users,id'], 'work_date' => ['required', 'date_format:Y-m-d'], 'started_at' => ['nullable', 'date_format:H:i'], 'finished_at' => ['nullable', 'date_format:H:i', 'after:started_at'], 'status' => ['required', 'in:present,remote,leave,sick,absent,day_off'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $userId = HrAccess::canViewTeam($request->user()) && ! empty($data['user_id']) ? (int) $data['user_id'] : $request->user()->id;
        $data['user_id'] = $userId;
        $person = User::whereDoesntHave('roles', fn ($query) => $query->whereIn('name', ['client_admin', 'client_user']))->findOrFail($userId);
        $data['source'] = 'manual';
        $data['excluded_from_auto'] = false;
        $schedule = $person->attendanceSchedules()->whereDate('effective_from', '<=', $data['work_date'])->latest('effective_from')->first();
        $data['scheduled_minutes'] = $schedule?->minutes() ?? 480;
        if (! in_array($data['status'], ['present', 'remote'], true)) {
            $data['started_at'] = $data['finished_at'] = null;
        }
        DB::transaction(function () use ($userId, $data): void {
            $person = User::lockForUpdate()->findOrFail($userId);
            HrAttendance::updateOrCreate(['user_id' => $userId, 'work_date' => $data['work_date']], $data);
            if (in_array($data['status'], ['present', 'remote'], true) && ! empty($data['started_at']) && ! empty($data['finished_at'])) {
                $person->forceFill(['attendance_last_started_at' => $data['started_at'], 'attendance_last_finished_at' => $data['finished_at']])->save();
            }
        });

        if ($request->boolean('attendance_sheet')) {
            return redirect()->route('hr.attendance.show', ['user_id' => $userId])->with('success', 'Wpis obecności został zapisany.');
        }

        return redirect()->route('hr.index', ['tab' => 'attendance'])->with('success', 'Wpis na liście obecności został zapisany.');
    }

    public function destroyAttendance(Request $request, HrAttendance $attendance): RedirectResponse
    {
        abort_unless($attendance->user_id === $request->user()->id || HrAccess::canViewTeam($request->user()), 403);
        $userId = $attendance->user_id;
        // Keep a tombstone so the automatic worker cannot recreate a deliberately removed day.
        $attendance->update(['excluded_from_auto' => true, 'source' => 'manual', 'started_at' => null, 'finished_at' => null, 'notes' => null]);

        if ($request->boolean('attendance_sheet')) {
            return redirect()->route('hr.attendance.show', ['user_id' => $userId])->with('success', 'Wpis obecności został usunięty.');
        }

        return redirect()->route('hr.index', ['tab' => 'attendance'])->with('success', 'Wpis obecności został usunięty.');
    }
}
