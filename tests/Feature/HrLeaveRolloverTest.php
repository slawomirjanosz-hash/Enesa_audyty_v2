<?php

use App\Models\HrLeave;
use App\Models\User;
use App\Services\HrLeaveBalance;
use Carbon\Carbon;

function rolloverEmployee(?int $annual = 20): User
{
    $user = User::factory()->create(['has_employment_contract' => true, 'is_active' => true]);
    $user->forceFill(['annual_leave_days' => $annual, 'annual_leave_effective_year' => $annual === null ? null : 2026])->save();
    $user->leaveEntitlements()->create(['year' => 2026, 'entitled_days' => 15]);

    return $user;
}

function rolloverLeave(User $user, string $date, string $status = 'approved'): HrLeave
{
    return HrLeave::create(['user_id' => $user->id, 'created_by' => $user->id, 'type' => 'annual',
        'start_date' => $date, 'end_date' => $date, 'days' => 1, 'document_date' => $date, 'approval_status' => $status, 'include_weekends' => false]);
}

test('January grants the configured annual pool plus unused days once and keeps opening balances separate', function () {
    $this->travelTo(Carbon::parse('2026-12-09 12:00', 'Europe/Warsaw'));
    $user = rolloverEmployee();
    rolloverLeave($user, '2026-12-08');
    expect($user->annualLeaveBalance(2026))->toMatchArray(['annual' => 15, 'carried' => 0, 'remaining' => 14]);
    expect($user->annualLeaveBalance(2027)['remaining'])->toBe(34);
    expect($user->leaveEntitlements()->count())->toBe(1);
    $this->travelTo(Carbon::parse('2027-01-01 00:01', 'Europe/Warsaw'));
    $this->artisan('hr:rollover-leave')->assertSuccessful();
    $this->artisan('hr:rollover-leave')->assertSuccessful();
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 20, 'carried' => 14, 'entitled' => 34, 'remaining' => 34]);
    expect($user->leaveEntitlements()->count())->toBe(2);
    expect($user->leaveEntitlements()->where('year', 2027)->first()->is_automatic)->toBeTrue();
    expect($user->annualLeaveBalance(2026)['remaining'])->toBe(14);
});

test('manual annual overrides survive and late approvals recalculate carry without duplicating it', function () {
    $this->travelTo(Carbon::parse('2027-01-01 08:00', 'Europe/Warsaw'));
    $user = rolloverEmployee(26);
    $user->leaveEntitlements()->create(['year' => 2027, 'entitled_days' => 21]);
    $pending = rolloverLeave($user, '2026-12-08', 'pending');
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 21, 'carried' => 15, 'remaining' => 36]);
    $pending->update(['approval_status' => 'approved']);
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 21, 'carried' => 14, 'remaining' => 35]);
    $user->leaveEntitlements()->where('year', 2027)->update(['entitled_days' => 22]);
    expect($user->annualLeaveBalance(2027)['remaining'])->toBe(36);
    $this->travelTo(Carbon::parse('2028-01-01 08:00', 'Europe/Warsaw'));
    expect($user->annualLeaveBalance(2028))->toMatchArray(['annual' => 26, 'carried' => 36, 'remaining' => 62]);
});

test('unknown annual allowances never repeat an opening balance and no history is invented', function () {
    $this->travelTo(Carbon::parse('2027-01-01 08:00', 'Europe/Warsaw'));
    $user = rolloverEmployee(null);
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 0, 'carried' => 15, 'remaining' => 15, 'annual_configured' => false]);
    expect($user->leaveEntitlements()->count())->toBe(1);
    $user->forceFill(['annual_leave_days' => 26, 'annual_leave_effective_year' => 2027])->save();
    $user->leaveEntitlements()->where('year', 2026)->delete();
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 26, 'carried' => 0]);
    expect($user->leaveEntitlements()->where('year', '<', 2027)->count())->toBe(0);
});

test('catchup creates missing years only from the configured effective year and never grants to nonemployees', function () {
    $this->travelTo(Carbon::parse('2028-01-01 08:00', 'Europe/Warsaw'));
    $user = rolloverEmployee(20);
    $this->artisan('hr:rollover-leave')->assertSuccessful();
    expect($user->leaveEntitlements()->count())->toBe(3);
    $outside = rolloverEmployee(26);
    $outside->update(['has_employment_contract' => false]);
    app(HrLeaveBalance::class)->ensureCurrentYear($outside);
    expect($outside->leaveEntitlements()->count())->toBe(1);
    $inactive = rolloverEmployee(26);
    $inactive->update(['is_active' => false]);
    app(HrLeaveBalance::class)->ensureCurrentYear($inactive);
    expect($inactive->leaveEntitlements()->count())->toBe(1);
});

test('rollover uses the Polish calendar year even while UTC is still December', function () {
    $user = rolloverEmployee(20);
    $this->travelTo(Carbon::parse('2026-12-31 23:05', 'UTC'));
    $this->artisan('hr:rollover-leave --scheduled')->assertSuccessful();
    expect($user->leaveEntitlements()->where('year', 2027)->value('entitled_days'))->toBe(20);
});

test('a leave spanning the year boundary is charged to each calendar year separately', function () {
    $this->travelTo(Carbon::parse('2027-01-03 15:00', 'Europe/Warsaw'));
    $user = rolloverEmployee(20);
    HrLeave::create(['user_id' => $user->id, 'created_by' => $user->id, 'type' => 'annual',
        'start_date' => '2026-12-31', 'end_date' => '2027-01-02', 'days' => 3,
        'document_date' => '2026-12-01', 'approval_status' => 'approved', 'include_weekends' => true]);
    expect($user->annualLeaveBalance(2026))->toMatchArray(['used' => 1, 'remaining' => 14]);
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 20, 'carried' => 14, 'used' => 2, 'remaining' => 32]);
});

test('legacy opening snapshots are not inflated by older historical pools', function () {
    $this->travelTo(Carbon::parse('2026-12-09 08:00', 'Europe/Warsaw'));
    $user = rolloverEmployee(20);
    $user->leaveEntitlements()->create(['year' => 2025, 'entitled_days' => 26]);
    $user->leaveEntitlements()->where('year', 2026)->update(['is_opening_balance' => true]);
    expect($user->annualLeaveBalance(2026))->toMatchArray(['annual' => 15, 'carried' => 0, 'remaining' => 15]);
    $this->travelTo(Carbon::parse('2027-01-01 08:00', 'Europe/Warsaw'));
    expect($user->annualLeaveBalance(2027))->toMatchArray(['annual' => 20, 'carried' => 15, 'remaining' => 35]);
});
