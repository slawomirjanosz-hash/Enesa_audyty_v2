<?php

use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\HrAttendance;
use App\Models\HrBusinessTrip;
use App\Models\HrLeave;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->viewer = User::factory()->create();
    $this->viewer->assignRole(Role::findOrCreate('superadmin'));
    $this->employee = User::factory()->create();
    $this->employee->assignRole(Role::findOrCreate('auditor'));
    $company = Company::create(['name' => 'Firma warstw', 'company_type' => 'client', 'status' => 'active']);
    $project = Project::create(['name' => 'Projekt warstw', 'number' => 'LAYERS/P', 'manager_id' => $this->employee->id, 'status' => 'active']);
    $audit = Audit::create(['title' => 'Audyt warstw', 'number' => 'LAYERS/A', 'company_id' => $company->id, 'manager_id' => $this->employee->id, 'status' => 'draft']);
    foreach ([['Zadanie CRM', []], ['Etap projektu', ['project_id' => $project->id]], ['Etap audytu', ['audit_id' => $audit->id]]] as [$title, $owner]) {
        Task::create($owner + ['title' => $title, 'assigned_to' => $this->employee->id, 'created_by' => $this->viewer->id, 'status' => 'todo', 'priority' => 'medium', 'due_date' => '2026-11-25']);
    }
    foreach (['task', 'meeting'] as $kind) {
        (new BoardTask)->forceFill(['title' => 'Wpis '.$kind, 'calendar_kind' => $kind, 'assigned_to' => $this->employee->id, 'created_by' => $this->viewer->id, 'status' => 'todo', 'due_date' => '2026-11-25'])->save();
    }
    HrBusinessTrip::create(['user_id' => $this->employee->id, 'purpose' => 'Wyjazd testowy', 'origin' => 'Cieszyn', 'destination' => 'Katowice', 'vehicle_type' => 'company', 'departure_at' => '2026-11-25 08:00', 'return_at' => '2026-11-25 16:00']);
    HrLeave::create(['user_id' => $this->employee->id, 'type' => 'annual', 'approval_status' => 'approved', 'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'days' => 1]);
    HrLeave::create(['user_id' => $this->employee->id, 'type' => 'sick_leave', 'approval_status' => 'recorded', 'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'days' => 1]);
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-11-25', 'status' => 'present', 'source' => 'manual']);
    HrAttendance::create(['user_id' => $this->employee->id, 'work_date' => '2026-11-26', 'status' => 'leave', 'source' => 'manual']);
    $this->actingAs($this->viewer);
});

test('calendar displays only the selected entry category', function (string $filter, array $tasks, array $personal, array $hrTitles) {
    $response = $this->get(route('calendar.index', ['month' => '2026-11', 'scope' => 'team', 'user_ids' => [$this->employee->id], $filter => 1]))->assertOk();
    expect($response->viewData('tasksByDate')->collapse()->pluck('title')->all())->toBe($tasks);
    expect($response->viewData('personalByDate')->collapse()->pluck('calendar_kind')->all())->toBe($personal);
    expect($response->viewData('hrEventsByDate')->collapse()->pluck('title')->all())->toBe($hrTitles);
    expect($response->viewData('stats')['month'])->toBe(count($tasks) + count($personal));
    expect(array_keys(array_filter($response->viewData('calendarEventFilters'))))->toBe([$filter]);
})->with([
    ['show_tasks', ['Zadanie CRM'], ['task'], []],
    ['show_meetings', [], ['meeting'], []],
    ['show_projects', ['Etap projektu'], [], []],
    ['show_audits', ['Etap audytu'], [], []],
    ['show_trips', [], [], ['Delegacja: Wyjazd testowy']],
    ['show_attendance', [], [], ['Obecność: Obecny']],
    ['show_leaves', [], [], ['Urlop wypoczynkowy', 'Obecność: Urlop']],
    ['show_sick_leave', [], [], ['Zwolnienie chorobowe (L4)']],
]);

test('calendar supports combined categories an empty selection and preserved navigation filters', function () {
    $query = ['month' => '2026-11', 'scope' => 'team', 'user_ids' => [$this->employee->id], 'show_leaves' => 1, 'show_sick_leave' => 1];
    $response = $this->get(route('calendar.index', $query))->assertOk();
    expect($response->viewData('tasksByDate'))->toBeEmpty();
    expect($response->viewData('personalByDate'))->toBeEmpty();
    expect($response->viewData('hrEventsByDate')->collapse())->toHaveCount(3);
    preg_match('/href="([^"]+)" aria-label="Następny miesiąc"/', $response->getContent(), $matches);
    parse_str(parse_url(html_entity_decode($matches[1]), PHP_URL_QUERY), $next);
    expect($next['month'])->toBe('2026-12');
    expect($next['user_ids'])->toBe([(string) $this->employee->id]);
    foreach ($response->viewData('calendarEventFilters') as $filter => $value) {
        expect($next[$filter])->toBe((string) $value);
    }
    $this->get(route('calendar.index', array_replace($query, ['show_leaves' => 0, 'show_sick_leave' => 0])))
        ->assertOk()->assertViewHas('tasksByDate', fn ($days) => $days->isEmpty())
        ->assertViewHas('personalByDate', fn ($days) => $days->isEmpty())
        ->assertViewHas('hrEventsByDate', fn ($days) => $days->isEmpty());
});

test('calendar entry category filters cannot bypass module or team access', function () {
    CompanySettings::create(['name' => 'Wybrane moduły', 'enabled_modules' => ['calendar', 'hr']]);
    $this->get(route('calendar.index', ['month' => '2026-11', 'scope' => 'team', 'show_projects' => 1, 'show_audits' => 1]))
        ->assertOk()->assertViewHas('tasksByDate', fn ($days) => $days->isEmpty())
        ->assertViewHas('calendarLayers', fn ($layers) => ! $layers['show_projects']['visible'] && ! $layers['show_audits']['visible']);
    $role = Role::findOrCreate('calendar-layers-own');
    $role->givePermissionTo([Permission::findOrCreate('calendar.view'), Permission::findOrCreate('hr.leaves.view')]);
    $limited = User::factory()->create();
    $limited->assignRole($role);
    HrLeave::create(['user_id' => $limited->id, 'type' => 'unpaid', 'approval_status' => 'approved', 'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'days' => 1]);
    $response = $this->actingAs($limited)->get(route('calendar.index', ['month' => '2026-11', 'scope' => 'team', 'user_ids' => [$this->employee->id], 'show_leaves' => 1, 'show_attendance' => 1, 'show_trips' => 1]))->assertOk();
    expect($response->viewData('scope'))->toBe('mine');
    expect($response->viewData('hrEventsByDate')->collapse()->pluck('title')->all())->toBe(['Urlop bezpłatny']);
    expect($response->viewData('calendarLayers')['show_attendance']['visible'])->toBeFalse();
    expect($response->viewData('calendarLayers')['show_trips']['visible'])->toBeFalse();
});
