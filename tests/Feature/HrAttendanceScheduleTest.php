<?php

use App\Models\CompanySettings;
use App\Models\HrAttendance;
use App\Models\HrAttendanceSchedule;
use App\Models\HrLeave;
use App\Models\User;
use App\Services\HrAttendanceService;
use App\Support\PolishWorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'Europe/Warsaw'));
    CompanySettings::create(['name' => 'PRINŻ test', 'enabled_modules' => ['hr', 'calendar', 'dashboard']]);
    $role = Role::findOrCreate('attendance_staff_test');
    foreach (['hr.attendance.view', 'calendar.view'] as $permission) {
        $role->givePermissionTo(Permission::findOrCreate($permission));
    }
    $this->employee = User::factory()->create(['is_active' => true])->assignRole($role);
    $this->other = User::factory()->create(['is_active' => true])->assignRole($role);
    $this->admin = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('superadmin'));
});

function attendanceSchedule(User $user, array $changes = []): HrAttendanceSchedule
{
    return HrAttendanceSchedule::create($changes + ['user_id' => $user->id, 'effective_from' => '2026-11-23', 'employment_fraction' => 'half', 'attendance_mode' => 'automatic', 'start_time' => '08:00']);
}

test('automatic half and full time use configured start and exclude weekends holidays and future days', function ($fraction, $finish, $minutes) {
    attendanceSchedule($this->employee, ['effective_from' => '2026-11-01', 'employment_fraction' => $fraction, 'start_time' => '07:30']);
    $service = app(HrAttendanceService::class);
    $service->syncUser($this->employee);
    $entry = HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-30')->firstOrFail();
    expect(substr($entry->started_at, 0, 5))->toBe('07:30')->and(substr($entry->finished_at, 0, 5))->toBe($finish)->and($entry->scheduled_minutes)->toBe($minutes);
    expect(HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-11')->exists())->toBeFalse()
        ->and(HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-28')->exists())->toBeFalse()
        ->and(HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '>', '2026-11-30')->exists())->toBeFalse();
    expect($service->syncUser($this->employee))->toBe(0);
})->with([['half', '11:30', 240], ['full', '15:30', 480]]);

test('manual mode does not create entries and automatic history preserves earlier working hours', function () {
    attendanceSchedule($this->employee, ['employment_fraction' => 'full']);
    attendanceSchedule($this->employee, ['effective_from' => '2026-11-26', 'employment_fraction' => 'half', 'start_time' => '09:00']);
    attendanceSchedule($this->employee, ['effective_from' => '2026-11-30', 'attendance_mode' => 'manual']);
    app(HrAttendanceService::class)->syncUser($this->employee);
    expect(substr(HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-23')->firstOrFail()->finished_at, 0, 5))->toBe('16:00')
        ->and(substr(HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-26')->firstOrFail()->finished_at, 0, 5))->toBe('13:00');
    $this->assertDatabaseMissing('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-11-30']);
});

test('approved leave and L4 clear automatic hours while pending and rejected requests do not', function () {
    attendanceSchedule($this->employee);
    foreach ([['2026-11-23', 'annual', 'approved'], ['2026-11-24', 'sick_leave', 'recorded'], ['2026-11-25', 'annual', 'pending'], ['2026-11-26', 'annual', 'rejected']] as [$date,$type,$status]) {
        HrLeave::create(['user_id' => $this->employee->id, 'created_by' => $this->employee->id, 'type' => $type, 'start_date' => $date, 'end_date' => $date, 'days' => 1, 'approval_status' => $status]);
    }
    app(HrAttendanceService::class)->syncUser($this->employee);
    $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-11-23', 'status' => 'leave', 'started_at' => null]);
    $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-11-24', 'status' => 'sick', 'finished_at' => null]);
    foreach (['2026-11-25', '2026-11-26'] as $date) {
        $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => $date, 'status' => 'present']);
    }
    $sheet = app(HrAttendanceService::class)->sheet($this->employee, '2026-11');
    expect($sheet['leave'])->toBe(240)->and($sheet['work'])->toBe(4 * 240);
});

test('manual corrections and explicitly removed days are never recreated by synchronization', function () {
    attendanceSchedule($this->employee);
    app(HrAttendanceService::class)->syncUser($this->employee);
    $this->actingAs($this->employee)->post(route('hr.attendance.store'), ['work_date' => '2026-11-23', 'status' => 'remote', 'started_at' => '10:00', 'finished_at' => '13:00', 'attendance_sheet' => 1])->assertSessionHasNoErrors();
    $deleted = HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-24')->firstOrFail();
    $this->delete(route('hr.attendance.destroy', $deleted), ['attendance_sheet' => 1])->assertRedirect(route('hr.attendance.show', ['user_id' => $this->employee->id]));
    app(HrAttendanceService::class)->syncUser($this->employee);
    $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-11-23', 'status' => 'remote', 'source' => 'manual']);
    expect($deleted->fresh()->excluded_from_auto)->toBeTrue();
    $this->post(route('hr.attendance.store'), ['work_date' => '2026-11-24', 'status' => 'day_off', 'notes' => 'Odbiór dnia wolnego'])->assertSessionHasNoErrors();
    app(HrAttendanceService::class)->syncUser($this->employee);
    expect($deleted->fresh()->excluded_from_auto)->toBeFalse()->and($deleted->fresh()->status)->toBe('day_off');
});

test('employee sees every month and calendar link but cannot read print edit or configure another employee', function () {
    attendanceSchedule($this->employee, ['effective_from' => '2026-10-01']);
    app(HrAttendanceService::class)->syncUser($this->employee);
    foreach ([[], ['print' => 1], ['print' => 1, 'month' => '2026-10']] as $query) {
        $this->actingAs($this->employee)->get(route('hr.attendance.show', $query))->assertOk()->assertSee($this->employee->name);
        $this->get(route('hr.attendance.show', $query + ['user_id' => $this->other->id]))->assertForbidden();
    }
    $this->get(route('hr.attendance.show'))->assertSee('month-2026-10', false)->assertSee('month-2026-11', false);
    $this->get(route('calendar.index', ['month' => '2026-11']))->assertOk()->assertSee('Moja lista obecności')->assertSee('Obecność: Obecny');
    $this->put(route('hr.attendance.settings', $this->other), [])->assertForbidden();
    $this->actingAs($this->admin)->get(route('hr.attendance.show', ['user_id' => $this->employee->id, 'print' => 1]))->assertOk()->assertSee('Podpis')->assertSee('Zatwierdził');
});

test('HR settings are validated saved and not granted to employees or clients', function () {
    $data = ['attendance_settings_present' => 1, 'employment_fraction' => 'half', 'attendance_mode' => 'automatic', 'attendance_start_time' => '09:15', 'attendance_effective_from' => '2026-11-23'];
    $this->actingAs($this->employee)->put(route('hr.attendance.settings', $this->employee), $data)->assertForbidden();
    $this->actingAs($this->admin)->put(route('hr.attendance.settings', $this->employee), $data)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('hr_attendance_schedules', ['user_id' => $this->employee->id, 'employment_fraction' => 'half', 'attendance_mode' => 'automatic']);
    $this->put(route('hr.attendance.settings', $this->other), array_replace($data, ['attendance_start_time' => '22:00']))->assertSessionHasErrors('attendance_start_time');
    $this->put(route('hr.attendance.settings', $this->other), array_replace($data, ['employment_fraction' => 'quarter']))->assertSessionHasErrors('employment_fraction');
    $client = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('client_user'));
    $this->put(route('hr.attendance.settings', $client), $data)->assertStatus(422);
});

test('attendance worker catches up a new month without a user opening the application', function () {
    attendanceSchedule($this->employee, ['effective_from' => '2026-10-30']);
    $this->artisan('hr:sync-attendance')->assertSuccessful();
    $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-10-30']);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Europe/Warsaw'));
    $this->artisan('hr:sync-attendance')->assertSuccessful();
    $this->assertDatabaseHas('hr_attendances', ['user_id' => $this->employee->id, 'work_date' => '2026-12-01']);
    expect(app(HrAttendanceService::class)->months($this->employee))->toBe(['2026-12', '2026-11', '2026-10']);
});

test('employee settings forms save attendance choices and unrelated edits preserve them', function () {
    $account = ['name' => 'Nowy pracownik', 'email' => 'attendance-created@example.test', 'role' => 'auditor', 'password' => 'password', 'send_email' => '0'];
    Role::findOrCreate('auditor');
    $schedule = ['attendance_settings_present' => 1, 'employment_fraction' => 'half', 'attendance_mode' => 'automatic', 'attendance_start_time' => '08:30', 'attendance_effective_from' => '2026-11-23'];
    $this->actingAs($this->admin)->post(route('settings.users.store'), $account + $schedule)->assertSessionHasNoErrors();
    $user = User::where('email', $account['email'])->firstOrFail();
    expect($user->attendanceSchedules()->sole()->employment_fraction)->toBe('half');
    $this->put(route('settings.users.update', $user), $account + ['phone' => '123456789'])->assertSessionHasNoErrors();
    expect($user->attendanceSchedules()->count())->toBe(1)->and($user->attendanceSchedules()->sole()->attendance_mode)->toBe('automatic');
    $this->get(route('settings.users.index'))->assertOk()->assertSee('edit_attendance_mode', false)->assertSee('Pół etatu');
});

test('later leave approval and withdrawal reconcile automatic rows without changing manual corrections', function () {
    attendanceSchedule($this->employee);
    $service = app(HrAttendanceService::class);
    $service->syncUser($this->employee);
    $leave = HrLeave::create(['user_id' => $this->employee->id, 'created_by' => $this->employee->id, 'type' => 'annual', 'start_date' => '2026-11-23', 'end_date' => '2026-11-23', 'days' => 1, 'approval_status' => 'pending']);
    $leave->update(['approval_status' => 'approved']);
    $service->syncUser($this->employee);
    $entry = HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-11-23')->firstOrFail();
    expect($entry->status)->toBe('leave')->and($entry->started_at)->toBeNull();
    $leave->delete();
    $service->syncUser($this->employee);
    expect($entry->fresh()->status)->toBe('present')->and(substr($entry->fresh()->finished_at, 0, 5))->toBe('12:00');
});

test('Polish working days include movable feasts and Christmas Eve from 2025', function () {
    foreach (['2026-04-06', '2026-06-04', '2026-12-24'] as $date) {
        expect(PolishWorkingDays::label(CarbonImmutable::parse($date)))->toBe('Święto');
    }
    expect(PolishWorkingDays::label(CarbonImmutable::parse('2024-12-24')))->toBeNull();
});

test('attendance calendar respects absence filters and does not duplicate the approved leave layer', function () {
    attendanceSchedule($this->employee);
    foreach ([['2026-11-23', 'annual', 'approved'], ['2026-11-24', 'sick_leave', 'recorded']] as [$date,$type,$status]) {
        HrLeave::create(['user_id' => $this->employee->id, 'created_by' => $this->employee->id, 'type' => $type, 'start_date' => $date, 'end_date' => $date, 'days' => 1, 'approval_status' => $status]);
    }
    app(HrAttendanceService::class)->syncUser($this->employee);
    $response = $this->actingAs($this->employee)->get(route('calendar.index', ['month' => '2026-11', 'show_leaves' => 0, 'show_sick_leave' => 0, 'show_attendance' => 1]))->assertOk();
    $titles = $response->viewData('hrEventsByDate')->collapse()->pluck('title');
    expect($titles)->not->toContain('Obecność: Urlop', 'Obecność: Chorobowe')->toContain('Obecność: Obecny');
    $this->employee->givePermissionTo(Permission::findOrCreate('hr.leaves.view'));
    $response = $this->get(route('calendar.index', ['month' => '2026-11']))->assertOk();
    $titles = $response->viewData('hrEventsByDate')->collapse()->pluck('title');
    expect($titles)->toContain('Urlop wypoczynkowy', 'Zwolnienie chorobowe (L4)')->not->toContain('Obecność: Urlop', 'Obecność: Chorobowe');
});
