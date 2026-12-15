<?php

use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\ClientProjectAccess;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('superadmin'));
    $this->company = Company::create(['name' => 'PRINŻ Cieszyn', 'company_type' => 'client', 'status' => 'active']);
    $this->otherCompany = Company::create(['name' => 'Inna firma', 'company_type' => 'client', 'status' => 'active']);
    $this->client = User::factory()->create(['name' => 'Klient Cieszyn']);
    $this->client->assignRole(Role::findOrCreate('client_user'));
    $this->client->companies()->attach($this->company);
    $this->project = Project::create(['number' => 'CLIENT/1', 'name' => 'Projekt przydzielony', 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'active', 'contract_value' => 987654.32, 'description' => 'POUFNY OPIS PROJEKTU']);
    $this->project->members()->attach($this->client);
    $this->otherProject = Project::create(['number' => 'CLIENT/2', 'name' => 'Projekt obcej firmy', 'company_id' => $this->otherCompany->id, 'manager_id' => $this->admin->id, 'status' => 'active']);
    // Even an erroneous historical assignment cannot bypass the company boundary.
    $this->otherProject->members()->attach($this->client);
    $this->unassigned = Project::create(['number' => 'CLIENT/3', 'name' => 'Projekt bez przydziału', 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'active']);
    $this->task = Task::create(['title' => 'Widoczne zadanie harmonogramu', 'project_id' => $this->project->id, 'start_date' => '2026-12-01', 'due_date' => '2026-12-15', 'progress' => 30, 'schedule_cost' => 123456.78, 'description' => 'POUFNA NOTATKA ZADANIA']);
    Task::create(['title' => 'UKRYTE ZADANIE OBCEJ FIRMY', 'project_id' => $this->otherProject->id]);
    Task::create(['title' => 'UKRYTE ZADANIE BEZ PRZYDZIAŁU', 'project_id' => $this->unassigned->id]);
    $this->actingAs($this->client);
});

test('client navigation stays consistent on board projects offer request profile and errors', function () {
    $this->get(route('board.mine'))->assertRedirect(route('client.board'));
    foreach (['client.board', 'client.projects.index', 'client.request-offer', 'profile.edit', 'client.dashboard'] as $name) {
        $this->get(route($name))->assertOk()->assertSee('data-client-standard-menu', false)
            ->assertSee(route('client.board'), false)->assertSee(route('client.projects.index'), false)->assertSee(route('client.request-offer'), false);
    }
    $this->get('/dashboard')->assertForbidden()->assertSee('data-client-standard-menu', false)->assertSee(route('client.projects.index'), false);
});

test('client sees only individually assigned projects of their company and only the schedule', function () {
    $this->get(route('client.projects.index'))->assertOk()->assertSee($this->project->name)->assertDontSee($this->otherProject->name)->assertDontSee($this->unassigned->name);
    $this->get(route('client.projects.show', $this->project))->assertOk()->assertSee($this->task->title)->assertSee('Tylko podgląd')
        ->assertDontSee('POUFNY OPIS PROJEKTU')->assertDontSee('POUFNA NOTATKA ZADANIA')->assertDontSee('987654')->assertDontSee('123456')
        ->assertDontSee('projects.finances')->assertDontSee('projects.requirements')->assertDontSee('data-card-status', false);
    foreach ([$this->otherProject, $this->unassigned] as $project) {
        $this->get(route('client.projects.show', $project))->assertNotFound();
    }
    $this->get(route('client.board'))->assertOk()->assertSee($this->task->title)->assertDontSee('UKRYTE ZADANIE')->assertDontSee('POUFNA NOTATKA');
});

test('membership and company access revocation take effect immediately including archived records', function () {
    $this->project->members()->detach($this->client);
    $this->get(route('client.projects.show', $this->project))->assertNotFound();
    $this->project->members()->attach($this->client);
    $this->client->companies()->updateExistingPivot($this->company->id, ['deleted_at' => now()]);
    $this->get(route('client.projects.show', $this->project))->assertNotFound();
    $this->client->companies()->updateExistingPivot($this->company->id, ['deleted_at' => null]);
    $this->company->update(['archived_at' => now()]);
    $this->get(route('client.projects.show', $this->project))->assertNotFound();
    $this->company->update(['archived_at' => null]);
    $this->project->delete();
    $this->get(route('client.board'))->assertOk()->assertDontSee($this->task->title);
});

test('client has no internal project access or mutation endpoints even when assigned', function () {
    foreach (['projects.show', 'projects.index'] as $name) {
        $this->get(route($name, $name === 'projects.show' ? $this->project : []))->assertForbidden();
    }
    $this->patch(route('projects.tasks.update', [$this->project, $this->task]), ['title' => 'Forgery'])->assertForbidden();
    $this->put(route('projects.update', $this->project), ['name' => 'Forgery'])->assertForbidden();
    $this->post(route('projects.finances.store', $this->project), [])->assertForbidden();
    $this->get(route('projects.requirements.export', $this->project))->assertForbidden();
    expect($this->task->fresh()->title)->toBe('Widoczne zadanie harmonogramu');
});

test('client admin still needs individual project assignment', function () {
    $this->client->syncRoles([Role::findOrCreate('client_admin')]);
    $this->get(route('client.projects.show', $this->unassigned))->assertNotFound();
    $this->get(route('client.projects.show', $this->project))->assertOk();
});

test('administrator can assign same-company clients but not foreign-company clients', function () {
    $this->actingAs($this->admin)->get(route('projects.show', $this->project))->assertOk()->assertSee($this->client->name);
    $data = ['number' => 'ASSIGN/1', 'name' => 'Nowy projekt klienta', 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'active', 'contract_value' => 0, 'member_ids' => [$this->client->id]];
    $this->post(route('projects.store'), $data)->assertSessionHasNoErrors();
    $project = Project::where('number', 'ASSIGN/1')->firstOrFail();
    expect(app(ClientProjectAccess::class)->projects($this->client)->whereKey($project->id)->exists())->toBeTrue();
    $data['number'] = 'ASSIGN/2';
    $data['company_id'] = $this->otherCompany->id;
    $this->post(route('projects.store'), $data)->assertSessionHasErrors('member_ids.0');
    expect(Project::where('number', 'ASSIGN/2')->exists())->toBeFalse();
});

test('client sorting happens before pagination and never widens the project scope', function () {
    foreach (range(1, 24) as $i) {
        $project = Project::create(['number' => 'SORT/'.$i, 'name' => sprintf('Sort %02d', $i), 'company_id' => $this->company->id, 'manager_id' => $this->admin->id, 'status' => 'active']);
        $project->members()->attach($this->client);
    }
    $this->get(route('client.projects.index', ['table_sort' => 'name', 'table_direction' => 'desc', 'q' => 'Sort']))->assertOk()
        ->assertSeeInOrder(['Sort 24', 'Sort 23', 'Sort 22'])->assertDontSee('Sort 01')->assertDontSee($this->otherProject->name);
    $this->get(route('client.projects.index', ['table_sort' => 'name', 'table_direction' => 'asc', 'q' => 'Sort']))->assertOk()->assertSeeInOrder(['Sort 01', 'Sort 02', 'Sort 03']);
    $this->get(route('client.projects.index', ['table_sort' => 'contract_value desc; --']))->assertOk()->assertDontSee($this->otherProject->name);
    $this->get(route('client.board', ['table_sort' => 'progress', 'table_direction' => 'desc']))->assertOk()->assertDontSee('UKRYTE ZADANIE');
});
