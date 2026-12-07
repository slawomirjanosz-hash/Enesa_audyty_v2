<?php

use App\Models\BoardTask;
use App\Models\CompanySettings;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\AssignedTaskReport;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

test('assigned task report shows only completed and overdue work commissioned to other people', function () {
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
    $author = User::factory()->create();
    $author->assignRole(Role::findOrCreate('superadmin'));
    $worker = User::factory()->create();
    $other = User::factory()->create();
    $base = ['created_by' => $author->id, 'assigned_to' => $worker->id, 'status' => 'todo'];
    $onTime = Task::create($base + ['title' => 'W terminie', 'due_date' => '2026-12-04']);
    $this->travelBack();
    $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
    $onTime->update(['status' => 'done']);
    $this->travelBack();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
    $onTime->update(['description' => 'Późniejsza edycja nie zmienia daty wykonania']);
    expect($onTime->fresh()->completed_at->toDateString())->toBe('2026-12-03');
    $onTime->delete();
    $late = Task::create($base + ['title' => 'Spóźnione', 'due_date' => '2026-12-03']);
    $late->update(['status' => 'done']);
    Task::create($base + ['title' => 'Przeterminowane', 'due_date' => '2026-12-01']);
    Task::create($base + ['title' => 'Jeszcze w terminie', 'due_date' => '2026-12-10']);
    Task::create(array_replace($base, ['title' => 'Dla siebie', 'assigned_to' => $author->id, 'due_date' => '2026-12-01']));
    Task::create(array_replace($base, ['title' => 'Zlecone przez inną osobę', 'created_by' => $other->id, 'due_date' => '2026-12-01']));
    $archived = Task::create($base + ['title' => 'Archiwalne niewykonane', 'due_date' => '2026-12-01']);
    $archived->delete();
    $legacy = Task::create(array_replace($base, ['title' => 'Bez znanej daty', 'status' => 'done', 'due_date' => '2026-12-01']));
    DB::table('tasks')->where('id', $legacy->id)->update(['completed_at' => null]);

    $entries = app(AssignedTaskReport::class)->forUser($author)->keyBy('title');
    expect($entries->keys()->sort()->values()->all())->toBe(['Bez znanej daty', 'Przeterminowane', 'Spóźnione', 'W terminie']);
    expect($entries['W terminie']['tone'])->toBe('done');
    expect($entries['W terminie']['people'])->toBe($worker->name);
    expect($entries['Spóźnione']['message'])->toBe('wykonane z opóźnieniem o 4 dni');
    expect($entries['Przeterminowane']['tone'])->toBe('overdue');
    expect($entries['Bez znanej daty']['message'])->toBe('wykonane — brak daty wykonania');
    $this->actingAs($author)->get(route('board.mine'))->assertOk()
        ->assertSee('Zlecone zadania')->assertSee('wykonane z opóźnieniem o 4 dni');
    $late->update(['status' => 'in_progress']);
    expect($late->fresh()->completed_at)->toBeNull();
    $this->travelBack();
});

test('report includes accessible project work caps at fifty and respects disabled CRM', function () {
    $author = User::factory()->create();
    $author->assignRole(Role::findOrCreate('superadmin'));
    $worker = User::factory()->create();
    $project = Project::create(['name' => 'Zlecenia', 'number' => 'REPORT', 'manager_id' => $author->id, 'status' => 'active']);
    BoardTask::create(['project_id' => $project->id, 'created_by' => $author->id, 'assigned_to' => $worker->id, 'title' => 'Projektowe wykonane', 'status' => 'done']);
    expect(app(AssignedTaskReport::class)->forUser($author)->pluck('title')->all())->toBe(['Projektowe wykonane']);
    expect(app(AssignedTaskReport::class)->forUser($author)->first()['source_name'])->toBe('Zlecenia');
    for ($i = 0; $i < 60; $i++) {
        Task::create(['created_by' => $author->id, 'assigned_to' => $worker->id, 'title' => 'Raport '.$i, 'status' => 'done']);
    }
    expect(app(AssignedTaskReport::class)->forUser($author))->toHaveCount(50);
    CompanySettings::query()->delete();
    CompanySettings::create(['name' => 'Firma', 'enabled_modules' => ['projects']]);
    expect(app(AssignedTaskReport::class)->forUser($author)->pluck('title')->all())->toBe(['Projektowe wykonane']);
    expect(app(AssignedTaskReport::class)->forUser($author)->first()['source_name'])->toBe('Zlecenia');
});
