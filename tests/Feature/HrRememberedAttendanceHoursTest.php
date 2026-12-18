<?php

use App\Models\HrAttendance;
use App\Models\HrAttendanceSchedule;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $role = Role::findOrCreate('remembered-attendance');
    $role->givePermissionTo(Permission::findOrCreate('hr.attendance.view'));
    $this->employee = User::factory()->create()->assignRole($role);
    $this->other = User::factory()->create()->assignRole($role);
    HrAttendanceSchedule::create(['user_id' => $this->employee->id, 'effective_from' => '2026-01-01', 'employment_fraction' => 'full', 'attendance_mode' => 'automatic', 'start_time' => '08:00']);
    $this->actingAs($this->employee);
});

test('saved hours override schedule suggestions in both forms and survive absences deletion and worker activity', function () {
    $this->getJson(route('hr.attendance.hours', ['work_date' => '2026-12-18']))->assertOk()->assertExactJson(['started_at' => '08:00', 'finished_at' => '16:00']);
    $entry = ['work_date' => '2026-12-17', 'status' => 'present', 'started_at' => '07:00', 'finished_at' => '15:00', 'attendance_sheet' => 1];
    $this->post(route('hr.attendance.store'), $entry)->assertSessionHasNoErrors();
    $this->getJson(route('hr.attendance.hours', ['work_date' => '2026-12-18']))->assertOk()->assertExactJson(['started_at' => '07:00', 'finished_at' => '15:00']);
    $this->get(route('hr.attendance.show'))->assertOk()->assertViewHas('defaultHours', ['started_at' => '07:00', 'finished_at' => '15:00'])
        ->assertSee('name="started_at" value="07:00"', false)->assertSee('name="finished_at" value="15:00"', false);
    $stored = HrAttendance::where('user_id', $this->employee->id)->whereDate('work_date', '2026-12-17')->firstOrFail();
    $this->delete(route('hr.attendance.destroy', $stored))->assertRedirect();
    $this->post(route('hr.attendance.store'), ['work_date' => '2026-12-18', 'status' => 'sick'])->assertSessionHasNoErrors();
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-12-19', 'status' => 'present', 'source' => 'automatic', 'started_at' => '08:00', 'finished_at' => '16:00']);
    $this->getJson(route('hr.attendance.hours', ['work_date' => '2026-12-21']))->assertOk()->assertJsonPath('started_at', '07:00')->assertJsonPath('finished_at', '15:00');
    expect($this->employee->fresh()->toArray())->not->toHaveKeys(['attendance_last_started_at', 'attendance_last_finished_at']);
});

test('existing employees use manual history ahead of automatic entries and schedule defaults', function () {
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-12-16', 'status' => 'present', 'source' => 'manual', 'started_at' => '07:00', 'finished_at' => '15:00']);
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-12-17', 'status' => 'present', 'source' => 'automatic', 'started_at' => '08:00', 'finished_at' => '16:00']);
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-12-18', 'status' => 'present', 'source' => 'manual', 'excluded_from_auto' => true, 'started_at' => '10:00', 'finished_at' => '18:00']);
    $this->getJson(route('hr.attendance.hours', ['work_date' => '2026-12-19']))->assertOk()->assertExactJson(['started_at' => '07:00', 'finished_at' => '15:00']);
});

test('last successful save wins even for an older date and failed or incomplete entries do not replace the remembered range', function () {
    $entry = ['work_date' => '2026-12-17', 'status' => 'present', 'started_at' => '07:00', 'finished_at' => '15:00'];
    $this->post(route('hr.attendance.store'), $entry)->assertSessionHasNoErrors();
    $this->post(route('hr.attendance.store'), array_replace($entry, ['work_date' => '2026-12-10', 'started_at' => '09:00', 'finished_at' => '17:00']))->assertSessionHasNoErrors();
    $this->post(route('hr.attendance.store'), array_replace($entry, ['started_at' => '19:00', 'finished_at' => '17:00']))->assertSessionHasErrorsIn('attendance', 'finished_at');
    $this->post(route('hr.attendance.store'), ['work_date' => '2026-12-16', 'status' => 'remote'])->assertRedirect();
    $this->getJson(route('hr.attendance.hours', ['work_date' => '2026-12-18']))->assertOk()->assertExactJson(['started_at' => '09:00', 'finished_at' => '17:00']);
});

test('each employee has separate hours and staff cannot read or overwrite another employees defaults', function () {
    $data = ['work_date' => '2026-12-17', 'status' => 'present', 'started_at' => '07:00', 'finished_at' => '15:00', 'user_id' => $this->other->id];
    $this->post(route('hr.attendance.store'), $data)->assertSessionHasNoErrors();
    expect($this->employee->fresh()->attendance_last_started_at)->toStartWith('07:00');
    expect($this->other->fresh()->attendance_last_started_at)->toBeNull();
    $this->getJson(route('hr.attendance.hours', ['user_id' => $this->other->id, 'work_date' => '2026-12-18']))->assertForbidden();
    $this->get(route('hr.attendance.show', ['user_id' => $this->other->id]))->assertForbidden();
    $admin = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($admin)->post(route('hr.attendance.store'), array_replace($data, ['started_at' => '09:00', 'finished_at' => '17:00']))->assertSessionHasNoErrors();
    $this->getJson(route('hr.attendance.hours', ['user_id' => $this->employee->id, 'work_date' => '2026-12-18']))->assertJsonPath('started_at', '07:00');
    $this->getJson(route('hr.attendance.hours', ['user_id' => $this->other->id, 'work_date' => '2026-12-18']))->assertJsonPath('started_at', '09:00');
});
