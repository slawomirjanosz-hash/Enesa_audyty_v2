<?php

use App\Mail\HrLeaveApproved;
use App\Mail\HrLeaveSubmitted;
use App\Models\CompanySettings;
use App\Models\HrLeave;
use App\Models\HrLeaveApprovalTask;
use App\Models\User;
use App\Services\HrLeaveReminderSelection;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function multiSupervisorUser(): User
{
    $u = User::factory()->create(['is_active' => true]);
    $role = Role::findOrCreate('multi_supervisor_employee');
    $role->givePermissionTo(Permission::findOrCreate('hr.leaves.view'));
    $u->assignRole($role);

    return $u;
}

function multiSupervisorRequest(): array
{
    return ['type' => 'annual', 'document_date' => '2026-12-21', 'start_date' => '2026-12-22', 'days' => 2, 'notes' => 'Poufny wniosek zespolu'];
}

beforeEach(function () {
    CompanySettings::create(['name' => 'HR multi', 'enabled_modules' => ['hr', 'dashboard']]);
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-12-21 08:00', 'Europe/Warsaw'));
});

test('all captured supervisors get submission mail but only the designated one receives a task reminders and decision power', function () {
    $primary = multiSupervisorUser();
    $observer = multiSupervisorUser();
    $unrelated = multiSupervisorUser();
    $employee = multiSupervisorUser();
    $employee->update(['supervisor_id' => $primary->id]);
    $employee->supervisors()->sync([$primary->id, $observer->id]);
    $this->actingAs($employee)->post(route('hr.leaves.store'), multiSupervisorRequest())->assertSessionHasNoErrors();
    $leave = HrLeave::sole();
    expect($leave->observers->pluck('id')->all())->toBe([$observer->id]);
    Mail::assertSent(HrLeaveSubmitted::class, fn ($m) => $m->hasTo($primary->email) && $m->canApprove);
    Mail::assertSent(HrLeaveSubmitted::class, fn ($m) => $m->hasTo($observer->email) && ! $m->canApprove);
    Mail::assertSentCount(2);
    expect(HrLeaveApprovalTask::sole()->assigned_to)->toBe($primary->id);
    expect(app(HrLeaveReminderSelection::class)->groups()->keys()->all())->toBe([$primary->id]);
    $team = route('hr.index', ['tab' => 'leaves', 'leave_scope' => 'team']);
    $this->actingAs($observer)->get($team)->assertOk()->assertSee('Poufny wniosek zespolu')->assertDontSee('name="decision"', false);
    $this->get(route('board.mine'))->assertOk()->assertDontSee('data-leave-task=', false);
    $decision = ['decision' => 'approved', 'approval_revision' => 1];
    $this->post(route('hr.leaves.decide', $leave), $decision)->assertForbidden();
    $this->put(route('hr.leaves.update', $leave), multiSupervisorRequest() + ['approval_revision' => 1])->assertForbidden();
    $this->delete(route('hr.leaves.destroy', $leave), ['approval_revision' => 1])->assertForbidden();
    $this->actingAs($unrelated)->get($team)->assertForbidden();
    $this->get(route('hr.leaves.pdf', $leave))->assertForbidden();
    $this->actingAs($primary)->post(route('hr.leaves.decide', $leave), $decision)->assertSessionHasNoErrors();
    $this->actingAs($observer)->get($team)->assertOk()->assertSee('Zaakceptowany');
    Mail::assertSent(HrLeaveApproved::class, fn ($m) => $m->hasTo($employee->email));
    Mail::assertSentCount(3);
    expect(app(HrLeaveReminderSelection::class)->groups())->toBeEmpty();
});

test('administrator configures multiple supervisors and a separate approver and invalid memberships and graph cycles are rejected', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('superadmin'));
    $first = multiSupervisorUser();
    $second = multiSupervisorUser();
    $role = Role::findOrCreate('auditor');
    $data = ['name' => 'Employee multi', 'email' => 'multi@example.test', 'role' => $role->name, 'supervisors_present' => 1,
        'supervisor_ids' => [$first->id, $second->id], 'supervisor_id' => $second->id];
    $this->actingAs($admin)->post(route('settings.users.store'), $data)->assertSessionHasNoErrors();
    $employee = User::where('email', $data['email'])->sole();
    expect($employee->supervisorIds())->toEqualCanonicalizing([$first->id, $second->id])->and($employee->supervisor_id)->toBe($second->id);
    $url = route('settings.users.update', $employee);
    $this->put($url, array_replace($data, ['supervisor_ids' => [$first->id]]))->assertSessionHasErrors('supervisor_id');
    $this->put($url, array_replace($data, ['supervisor_id' => null]))->assertSessionHasErrors('supervisor_id');
    $this->put($url, array_replace($data, ['supervisor_ids' => [$employee->id], 'supervisor_id' => $employee->id]))->assertSessionHasErrors('supervisor_id');
    $first->supervisors()->attach($employee->id);
    $this->put($url, $data)->assertSessionHasErrors('supervisor_id');
    $first->supervisors()->detach();
    $this->put($url, array_replace($data, ['supervisor_ids' => [], 'supervisor_id' => null]))->assertSessionHasNoErrors();
    expect($employee->fresh()->supervisorIds())->toBe([])->and($employee->fresh()->supervisor_id)->toBeNull();
    $this->actingAs($first)->put($url, $data)->assertForbidden();
});

test('observer membership is captured per request and L4 does not retain informational access', function () {
    $primary = multiSupervisorUser();
    $observer = multiSupervisorUser();
    $employee = multiSupervisorUser();
    $employee->update(['supervisor_id' => $primary->id]);
    $employee->supervisors()->sync([$primary->id, $observer->id]);
    $this->actingAs($employee)->post(route('hr.leaves.store'), multiSupervisorRequest())->assertSessionHasNoErrors();
    $leave = HrLeave::sole();
    $employee->supervisors()->sync([$primary->id]);
    $this->actingAs($observer)->get(route('hr.index', ['tab' => 'leaves', 'leave_scope' => 'team']))->assertOk()->assertSee('Poufny wniosek zespolu');
    $this->actingAs($employee)->put(route('hr.leaves.update', $leave), array_replace(multiSupervisorRequest(), ['type' => 'sick_leave', 'approval_revision' => 1]))->assertSessionHasNoErrors();
    expect($leave->fresh()->observers)->toHaveCount(0);
    $this->actingAs($observer)->get(route('hr.leaves.pdf', $leave))->assertForbidden();
    Mail::assertSentCount(2);
    expect((new HrLeaveSubmitted($leave->id, false))->render())->toContain('informacyjnie')->not->toContain('zapisać decyzję');
});

test('migration preserves the old designated supervisor without adding observers to old requests', function () {
    $manager = multiSupervisorUser();
    $employee = multiSupervisorUser();
    $employee->update(['supervisor_id' => $manager->id]);
    $leave = HrLeave::create(multiSupervisorRequest() + ['user_id' => $employee->id, 'created_by' => $employee->id,
        'end_date' => '2026-12-23', 'approver_id' => $manager->id, 'approval_status' => 'pending']);
    $migration = require database_path('migrations/2026_12_21_120000_add_multiple_hr_supervisors.php');
    $migration->down();
    $migration->up();
    expect($employee->fresh()->supervisorIds())->toBe([$manager->id]);
    expect($employee->fresh()->supervisor_id)->toBe($manager->id);
    expect($leave->fresh()->observers)->toHaveCount(0);
});
