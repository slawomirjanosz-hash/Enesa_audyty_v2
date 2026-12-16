<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\HrBusinessTrip;
use App\Models\HrLeave;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('admin views own and team tasks in the monthly calendar', function () {
    $admin = User::factory()->create(['name' => 'Anna Administrator']);
    $admin->assignRole('admin');
    $employee = User::factory()->create(['name' => 'Piotr Pracownik']);
    $employee->assignRole('auditor');
    $company = Company::create(['name' => 'Klient kalendarza', 'company_type' => 'client', 'status' => 'active']);
    $project = Project::create([
        'number' => 'PRJ-CAL-1',
        'name' => 'Projekt kalendarza',
        'company_id' => $company->id,
        'manager_id' => $admin->id,
        'created_by' => $admin->id,
        'status' => 'active',
    ]);

    Task::create([
        'title' => 'Moje zadanie CRM',
        'company_id' => $company->id,
        'assigned_to' => $admin->id,
        'created_by' => $admin->id,
        'status' => 'todo',
        'priority' => 'high',
        'due_date' => '2026-08-20',
    ]);
    HrBusinessTrip::create([
        'user_id' => $employee->id, 'purpose' => 'Targi energetyczne',
        'departure_at' => '2026-08-21 08:00', 'return_at' => '2026-08-22 18:00',
        'origin' => 'Cieszyn', 'destination' => 'Poznań', 'vehicle_type' => 'company',
    ]);
    HrLeave::create([
        'user_id' => $admin->id, 'type' => 'annual', 'start_date' => '2026-08-24',
        'end_date' => '2026-08-25', 'days' => 2, 'include_weekends' => false,
    ]);
    Task::create([
        'title' => 'Zadanie projektowe pracownika',
        'company_id' => $company->id,
        'project_id' => $project->id,
        'assigned_to' => $employee->id,
        'created_by' => $admin->id,
        'status' => 'in_progress',
        'priority' => 'medium',
        'due_date' => '2026-08-21',
    ]);

    $this->actingAs($admin)
        ->get(route('calendar.index', ['month' => '2026-08', 'scope' => 'mine']))
        ->assertOk()
        ->assertSee('Moje zadanie CRM')
        ->assertDontSee('Zadanie projektowe pracownika')
        ->assertSee('Urlop wypoczynkowy')
        ->assertDontSee('Targi energetyczne')
        ->assertSee('Cały zespół')
        ->assertSee('Piotr Pracownik')
        ->assertSee('Numer tygodnia')
        ->assertSee('Tydz.<br>31', false);

    $this->actingAs($admin)
        ->get(route('calendar.index', ['month' => '2026-08', 'scope' => 'team']))
        ->assertOk()
        ->assertSee('Moje zadanie CRM')
        ->assertSee('Zadanie projektowe pracownika')
        ->assertSee('Projekt kalendarza')
        ->assertSee('Delegacja: Targi energetyczne')
        ->assertSee('Urlop wypoczynkowy');
});

test('staff member without team permission sees only own calendar', function () {
    $ownCalendarRole = Role::findOrCreate('pracownik_kalendarza');
    $ownCalendarRole->givePermissionTo(Permission::findOrCreate('calendar.view'));
    $employee = User::factory()->create(['name' => 'Jan Własny']);
    $employee->assignRole($ownCalendarRole);
    $otherEmployee = User::factory()->create(['name' => 'Ewa Inna']);
    $otherEmployee->assignRole('auditor');

    Task::create([
        'title' => 'Widoczne własne zadanie',
        'assigned_to' => $employee->id,
        'created_by' => $employee->id,
        'status' => 'todo',
        'priority' => 'medium',
        'due_date' => '2026-08-22',
    ]);
    Task::create([
        'title' => 'Ukryte zadanie innej osoby',
        'assigned_to' => $otherEmployee->id,
        'created_by' => $otherEmployee->id,
        'status' => 'todo',
        'priority' => 'medium',
        'due_date' => '2026-08-22',
    ]);

    $this->actingAs($employee)
        ->get(route('calendar.index', ['month' => '2026-08', 'scope' => 'team', 'user_id' => $otherEmployee->id]))
        ->assertOk()
        ->assertSee('Widoczne własne zadanie')
        ->assertDontSee('Ukryte zadanie innej osoby')
        ->assertDontSee('Cały zespół')
        ->assertDontSee('Ewa Inna');
});

test('calendar remains in navigation while chat replaces the floating shortcut', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $response = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Kalendarz')
        ->assertDontSee('class="calendar-quick-link"', false)
        ->assertSee('aria-label="Otwórz czat"', false)
        ->assertSee('href="'.route('calendar.index').'"', false)
        ->assertDontSee('data-tooltip="Kalendarz"', false);

    $response->assertSeeInOrder(['Ustawienia', 'Kalendarz']);

    $role = Role::findOrCreate('bez_kalendarza');
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)->get(route('calendar.index'))->assertForbidden();
});

test('disabled calendar module disappears from navigation and rejects direct access', function () {
    CompanySettings::create([
        'name' => 'Firma bez kalendarza',
        'enabled_modules' => ['dashboard', 'crm', 'projects'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('class="calendar-quick-link"', false)
        ->assertSee('aria-label="Otwórz czat"', false)
        ->assertDontSee('href="'.route('calendar.index').'"', false);

    $this->actingAs($admin)->get(route('calendar.index'))->assertForbidden();
});

test('calendar combines project selection with independent leave and sick leave toggles', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('superadmin'));
    $project = Project::create(['name' => 'Wybrany projekt', 'number' => 'FILTER-1', 'manager_id' => $user->id, 'status' => 'active']);
    $other = Project::create(['name' => 'Drugi projekt', 'number' => 'FILTER-2', 'manager_id' => $user->id, 'status' => 'active']);
    foreach ([$project, $other] as $item) {
        Task::create(['title' => 'Termin '.$item->number, 'project_id' => $item->id, 'assigned_to' => $user->id, 'status' => 'todo', 'due_date' => '2026-11-25']);
    }
    foreach (['annual', 'sick_leave'] as $type) {
        HrLeave::create(['user_id' => $user->id, 'type' => $type, 'approval_status' => 'approved', 'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'days' => 1]);
    }
    $url = route('calendar.index', ['month' => '2026-11', 'scope' => 'team', 'project_scope' => 'selected', 'project_ids' => [$project->id], 'show_projects' => 1, 'show_leaves' => 0, 'show_sick_leave' => 1]);
    $this->actingAs($user)->get($url)->assertOk()->assertSee('Pokaż wszystkie osoby')
        ->assertViewHas('tasksByDate', fn ($days) => $days->flatten()->pluck('title')->all() === ['Termin FILTER-1'])
        ->assertViewHas('hrEventsByDate', fn ($days) => $days->flatten(1)->pluck('class')->all() === ['sick-leave']);
    foreach ([0, 1] as $projects) {
        foreach ([0, 1] as $leaves) {
            foreach ([0, 1] as $sick) {
                foreach (['all', 'selected'] as $selection) {
                    $this->get(route('calendar.index', ['month' => '2026-11', 'scope' => 'team', 'show_projects' => $projects, 'project_scope' => $selection, 'project_ids' => [$project->id], 'show_leaves' => $leaves, 'show_sick_leave' => $sick]))
                        ->assertOk()
                        ->assertViewHas('showProjects', (bool) $projects)
                        ->assertViewHas('selectedProjectIds', [$project->id])
                        ->assertViewHas('tasksByDate', fn ($days) => $days->flatten()->count() === ($projects ? ($selection === 'all' ? 2 : 1) : 0))
                        ->assertViewHas('hrEventsByDate', fn ($days) => $days->flatten(1)->count() === $leaves + $sick);
                }
            }
        }
    }
    $this->get(route('calendar.index', ['month' => '2026-11', 'project_scope' => 'selected', 'project_ids' => [999999]]))->assertForbidden();
});
