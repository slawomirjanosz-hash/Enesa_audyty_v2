<?php

use App\Models\Company;
use App\Models\CrmOpportunity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;

function bulkTaskUser(bool $admin = false): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate($admin ? 'superadmin' : 'bulk_employee'));
    if (! $admin) {
        $user->givePermissionTo('crm.tasks.own.manage');
    }

    return $user;
}

test('bulk archive rejects an unfinished task without changing the completed one and checks revisions', function () {
    $user = bulkTaskUser();
    $done = Task::create(['title' => 'Wykonane', 'created_by' => $user->id, 'assigned_to' => $user->id, 'status' => 'done']);
    $open = Task::create(['title' => 'Otwarte', 'created_by' => $user->id, 'assigned_to' => $user->id, 'status' => 'todo']);
    $data = ['action' => 'archive', 'confirm' => 1, 'task_ids' => [$done->id, $open->id], 'revisions' => [$done->id => 1, $open->id => 1]];
    $this->actingAs($user)->post(route('crm.tasks.bulk-actions'), $data)->assertSessionHasErrors(['action'], errorBag: 'bulkTasks');
    expect(Task::count())->toBe(2);
    $this->post(route('crm.tasks.bulk-actions'), array_replace($data, ['task_ids' => [$done->id], 'revisions' => [$done->id => 99]]))->assertStatus(409);
    expect(Task::count())->toBe(2);
    $open->update(['status' => 'done']);
    $data['revisions'][$open->id] = $open->fresh()->board_revision;
    $this->post(route('crm.tasks.bulk-actions'), $data)->assertRedirect(route('crm.index', ['tab' => 'tasks']));
    expect(Task::count())->toBe(0);
    $this->assertSoftDeleted($done);
    $this->assertSoftDeleted($open);
});

test('bulk actions respect individual permissions and permanent deletion is administrator only', function () {
    $user = bulkTaskUser();
    $other = bulkTaskUser();
    $own = Task::create(['title' => 'Moje', 'created_by' => $user->id, 'assigned_to' => $user->id, 'status' => 'done']);
    $foreign = Task::create(['title' => 'Cudze', 'assigned_to' => $other->id, 'status' => 'done']);
    $data = ['action' => 'archive', 'confirm' => 1, 'task_ids' => [$own->id, $foreign->id], 'revisions' => [$own->id => 1, $foreign->id => 1]];
    $this->actingAs($user)->post(route('crm.tasks.bulk-actions'), $data)->assertForbidden();
    expect(Task::count())->toBe(2);
    $this->post(route('crm.tasks.bulk-actions'), array_replace($data, ['action' => 'delete']))->assertForbidden();
    $this->actingAs(bulkTaskUser(true))->post(route('crm.tasks.bulk-actions'), array_replace($data, ['action' => 'delete']))->assertSessionHasNoErrors();
    $this->assertDatabaseMissing('tasks', ['id' => $own->id]);
    $this->assertDatabaseMissing('tasks', ['id' => $foreign->id]);
});

test('personal board and CRM use the same creation form and preserve company and opportunity links', function () {
    Mail::fake();
    $user = bulkTaskUser(true);
    $worker = bulkTaskUser();
    $company = Company::create(['name' => 'Klient wspólnego formularza', 'company_type' => 'client', 'status' => 'active']);
    $lead = CrmOpportunity::create(['title' => 'Powiązana szansa', 'company_id' => $company->id, 'stage' => 'new_lead', 'created_by' => $user->id]);
    foreach ([route('board.mine'), route('crm.index', ['tab' => 'tasks'])] as $url) {
        $this->actingAs($user)->get($url)->assertOk()->assertSee('data-crm-task-create', false)
            ->assertSee('name="company_id"', false)->assertSee('name="crm_opportunity_id"', false)->assertSee('Klient wspólnego formularza')->assertSee('Powiązana szansa');
    }
    $this->post(route('crm.tasks.store'), ['title' => 'Powiązane zadanie', 'assigned_to' => $worker->id, 'company_id' => $company->id, 'crm_opportunity_id' => $lead->id, 'priority' => 'medium', 'status' => 'todo', 'return_to_board' => 1])->assertRedirect(route('board.mine'));
    $task = Task::where('title', 'Powiązane zadanie')->sole();
    expect($task->company_id)->toBe($company->id)->and($task->crm_opportunity_id)->toBe($lead->id);
    $this->get(route('crm.index', ['tab' => 'tasks']))->assertOk()->assertSee('data-task-select-all="my-tasks-tbody"', false)->assertSee('data-task-select-all="team-tasks-tbody"', false);
});
