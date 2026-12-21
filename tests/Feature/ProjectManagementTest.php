<?php

use App\Exports\ProjectGanttExport;
use App\Exports\ProjectRequirementsListExport;
use App\Exports\ProjectRequirementsTemplateExport;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\Project;
use App\Models\ProjectDocumentFolder;
use App\Models\ProjectDocumentShare;
use App\Models\ProjectFinancialEntry;
use App\Models\ProjectRequirement;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['superadmin', 'admin', 'auditor_senior', 'auditor', 'client_admin', 'client_user'] as $role) {
        Role::findOrCreate($role);
    }
});

test('completed projects have a separate paginated section with project access and financial permissions preserved', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $member = User::factory()->create();
    $role = Role::findOrCreate('completed_project_viewer');
    $role->givePermissionTo(Permission::findOrCreate('projects.view'));
    $member->assignRole($role);
    $active = Project::create(['number' => 'ACTIVE/1', 'name' => 'Bieżący projekt', 'status' => 'active', 'manager_id' => $admin->id]);
    $active->members()->attach($member);
    for ($i = 1; $i <= 21; $i++) {
        $project = Project::create(['number' => 'DONE/'.$i, 'name' => 'Zakończony projekt '.$i, 'status' => 'completed', 'manager_id' => $admin->id, 'contract_value' => 987654.32]);
        $project->members()->attach($member);
    }
    Project::create(['number' => 'HIDDEN/1', 'name' => 'Niedostępny zakończony', 'status' => 'completed', 'manager_id' => $admin->id]);
    $response = $this->actingAs($member)->get(route('projects.index'))->assertOk()
        ->assertSee('Bieżący projekt')->assertSee('Projekty zakończone')
        ->assertDontSee('Niedostępny zakończony')->assertDontSee('987 654,32');
    expect($response->viewData('projects')->total())->toBe(1)
        ->and($response->viewData('completedProjects')->total())->toBe(21)
        ->and(substr_count($response->getContent(), 'class="workspace-tile"'))->toBe(21);
    $page = $this->get(route('projects.index', ['completed_page' => 2]))->assertOk()->assertSee('Bieżący projekt');
    expect($page->viewData('completedProjects')->count())->toBe(1);
    expect($this->get(route('projects.index', ['status' => 'completed']))->assertOk()->viewData('projects')->total())->toBe(0);
    $this->get(route('projects.index', ['status' => 'active']))->assertOk()->assertDontSee('id="completed-projects-title"', false);
});

test('admin creates a project with manager and team', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $member = User::factory()->create();
    $member->assignRole('auditor');
    $company = Company::create(['name' => 'Klient projektu']);

    $this->actingAs($admin)->post(route('projects.store'), [
        'number' => 'PRJ/2026/001',
        'name' => 'Modernizacja instalacji',
        'company_id' => $company->id,
        'manager_id' => $manager->id,
        'member_ids' => [$member->id],
        'status' => 'active',
        'start_date' => '2026-08-01',
        'end_date' => '2026-10-31',
        'contract_value' => 250000,
    ])->assertRedirect();

    $project = Project::firstOrFail();
    expect($project->manager_id)->toBe($manager->id)
        ->and($project->members->pluck('id'))->toContain($manager->id, $member->id);

    $this->actingAs($member)->get(route('projects.show', $project))->assertOk();
});

test('admin copies a project structure under a new number without finances and documents', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $member = User::factory()->create();
    $project = Project::create([
        'number' => 'PRJ/COPY/001', 'name' => 'Projekt wzorcowy',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 125000,
        'start_date' => '2026-09-01', 'end_date' => '2026-10-31', 'created_by' => $admin->id,
    ]);
    $project->members()->attach([$admin->id, $member->id]);
    $firstTask = Task::create([
        'title' => 'Etap pierwszy', 'project_id' => $project->id, 'assigned_to' => $member->id,
        'created_by' => $admin->id, 'status' => 'done', 'priority' => 'high', 'progress' => 100,
        'start_date' => '2026-09-01', 'due_date' => '2026-09-05', 'project_position' => 1,
    ]);
    Task::create([
        'title' => 'Etap drugi', 'project_id' => $project->id, 'assigned_to' => $admin->id,
        'depends_on_task_id' => $firstTask->id, 'created_by' => $admin->id, 'status' => 'in_progress',
        'priority' => 'medium', 'progress' => 60, 'start_date' => '2026-09-06',
        'due_date' => '2026-09-10', 'project_position' => 2,
    ]);
    ProjectRequirement::create([
        'project_id' => $project->id, 'type' => 'material', 'name' => 'Centrala',
        'quantity' => 1, 'unit' => 'szt.', 'estimated_cost' => 15000, 'status' => 'purchased',
        'created_by' => $admin->id,
    ]);
    ProjectFinancialEntry::create([
        'project_id' => $project->id, 'type' => 'invoice', 'name' => 'Faktura zaliczkowa',
        'amount' => 10000, 'status' => 'issued', 'entry_date' => '2026-09-01',
        'created_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)->post(route('projects.copy', $project), [
        'number' => 'PRJ/COPY/002',
        'name' => 'Projekt podobny',
    ]);

    $copy = Project::where('number', 'PRJ/COPY/002')->firstOrFail();
    $response->assertRedirect(route('projects.show', $copy))->assertSessionHas('success');
    expect($copy->name)->toBe('Projekt podobny')
        ->and($copy->status)->toBe('planned')
        ->and($copy->members->pluck('id'))->toContain($admin->id, $member->id)
        ->and($copy->tasks)->toHaveCount(2)
        ->and($copy->tasks->every(fn (Task $task) => $task->status === 'todo' && $task->progress === 0))->toBeTrue()
        ->and($copy->tasks->last()->depends_on_task_id)->toBe($copy->tasks->first()->id)
        ->and($copy->requirements)->toHaveCount(1)
        ->and($copy->requirements->first()->status)->toBe('planned')
        ->and($copy->financialEntries)->toHaveCount(0)
        ->and($copy->documents)->toHaveCount(0);
});

test('uploaded project document remains visible after reopening the project', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/DOC/001', 'name' => 'Projekt z dokumentem',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 0,
        'created_by' => $admin->id,
    ]);
    $project->members()->attach($admin);

    $this->actingAs($admin)->post(route('projects.documents.store', $project), [
        'files' => [
            UploadedFile::fake()->create('instrukcja projektu.pdf', 120, 'application/pdf'),
            UploadedFile::fake()->create('schemat projektu.xlsx', 80, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ],
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'documents']))
        ->assertSessionHas('success');

    expect(Document::where('project_id', $project->id)->count())->toBe(2);
    $document = Document::where('project_id', $project->id)->where('original_filename', 'instrukcja projektu.pdf')->firstOrFail();
    Storage::disk('local')->assertExists($document->stored_path);

    $this->actingAs($admin)->get(route('projects.show', ['project' => $project, 'tab' => 'documents']))
        ->assertOk()
        ->assertSee('instrukcja projektu.pdf')
        ->assertSee('schemat projektu.xlsx')
        ->assertSee('data-document-sort="name"', false)
        ->assertSee('data-document-sort="size"', false)
        ->assertSee('data-document-sort="uploader"', false)
        ->assertSee('data-document-sort="date"', false)
        ->assertSee(route('projects.documents.download', [$project, $document]));
});

test('project folder can be securely shared for viewing and external uploads', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/SHARE/001', 'name' => 'Projekt udostępniony',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 0,
        'created_by' => $admin->id,
    ]);
    $project->members()->attach($admin);

    $this->actingAs($admin)->post(route('projects.document-folders.store', $project), [
        'name' => 'Dokumentacja projektantów',
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'documents']));

    $folder = ProjectDocumentFolder::firstOrFail();
    $this->actingAs($admin)->post(route('projects.document-folders.shares.store', [$project, $folder]), [
        'access_level' => 'upload',
    ])->assertSessionHas('success');
    $share = ProjectDocumentShare::firstOrFail();
    CompanySettings::query()->updateOrCreate(['id' => 1], [
        'name' => 'Firma testowa',
        'primary_color' => '#24446A',
    ]);

    $showUrl = URL::signedRoute('public.project-documents.show', $share);
    $uploadUrl = URL::signedRoute('public.project-documents.upload', $share);
    $this->get($showUrl)
        ->assertOk()
        ->assertSee('Dokumentacja projektantów')
        ->assertSee('Prześlij pliki do projektu')
        ->assertSee('--brand:#24446A', false);
    $this->post($uploadUrl, [
        'files' => [
            UploadedFile::fake()->create('rysunek.pdf', 80, 'application/pdf'),
            UploadedFile::fake()->create('obliczenia.xlsx', 60, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ],
    ])->assertRedirect($showUrl);

    expect(Document::where('project_document_folder_id', $folder->id)->count())->toBe(2);
    $document = Document::where('project_document_folder_id', $folder->id)->firstOrFail();
    expect($document->uploaded_by)->toBeNull();
    Storage::disk('local')->assertExists($document->stored_path);
    $this->get($showUrl)
        ->assertOk()
        ->assertSee('data-document-sort="name"', false)
        ->assertSee('data-document-sort="size"', false)
        ->assertSee('data-document-sort="uploader"', false)
        ->assertSee('data-document-sort="date"', false)
        ->assertSee('rysunek.pdf')
        ->assertSee('obliczenia.xlsx');
    $this->get(URL::signedRoute('public.project-documents.download', [$share, $document]))->assertOk();
    $this->get(route('public.project-documents.show', $share))->assertForbidden();

    $share->update(['access_level' => 'view']);
    $this->post(URL::signedRoute('public.project-documents.upload', $share), [
        'file' => UploadedFile::fake()->create('niedozwolony.pdf', 10, 'application/pdf'),
    ])->assertForbidden();

    $this->actingAs($admin)->patch(route('projects.document-folders.shares.revoke', [$project, $folder, $share]))
        ->assertSessionHas('success');
    $this->get($showUrl)->assertStatus(410);
});

test('project removal requires explicit permission even with operational full access', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $operator = User::factory()->create();
    $operatorRole = Role::findOrCreate('operator_z_pelnym_dostepem');
    $operatorRole->givePermissionTo([
        Permission::findOrCreate('system.full_access'),
    ]);
    $operator->assignRole($operatorRole);
    $project = Project::create([
        'number' => 'PRJ/DELETE/001', 'name' => 'Projekt utworzony omyłkowo',
        'manager_id' => $admin->id, 'status' => 'planned', 'contract_value' => 0,
        'created_by' => $admin->id,
    ]);
    $project->members()->attach([$admin->id, $operator->id]);

    $this->actingAs($operator)->get(route('projects.index'))->assertOk()->assertDontSee('project-delete-button');
    $this->actingAs($admin)->get(route('projects.index'))->assertOk()->assertDontSee('project-delete-button');

    $this->actingAs($operator)->get(route('projects.show', $project))
        ->assertOk()
        ->assertDontSee('Usuń projekt');
    $this->actingAs($operator)->delete(route('projects.destroy', $project))->assertForbidden();
    $this->assertDatabaseHas('projects', ['id' => $project->id, 'deleted_at' => null]);

    $operatorRole->givePermissionTo(Permission::findOrCreate('projects.delete'));
    $this->actingAs($operator->fresh())->get(route('projects.show', $project))->assertOk()->assertSee('Usuń projekt');

    $this->actingAs($admin)->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('Usuń projekt');
    $this->actingAs($admin)->delete(route('projects.destroy', $project))
        ->assertRedirect(route('projects.index'))
        ->assertSessionHas('success');
    $this->assertSoftDeleted('projects', ['id' => $project->id]);
    $this->get(route('projects.index'))->assertOk()->assertDontSee('Projekt utworzony omyłkowo');
    $this->get(route('projects.show', $project))->assertNotFound();
});

test('completed project deletion is available inside project only and preserves related tasks', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $project = Project::create(['number' => 'DONE/DELETE/1', 'name' => 'Zduplikowany zakończony', 'status' => 'completed', 'manager_id' => $admin->id]);
    $project->members()->attach($admin);
    $task = Task::create(['project_id' => $project->id, 'title' => 'Zachowane zadanie', 'status' => 'pending', 'priority' => 'medium', 'assigned_to' => $admin->id]);
    $this->actingAs($admin)->get(route('projects.index'))->assertOk()->assertSee('project-row-actions')->assertDontSee('project-delete-button');
    $this->get(route('projects.show', $project))->assertOk()->assertSee('project-delete-button');
    $this->delete(route('projects.destroy', $project))->assertRedirect(route('projects.index'));
    $this->assertSoftDeleted($project);
    $this->assertDatabaseHas('tasks', ['id' => $task->id, 'project_id' => $project->id]);
    expect(Project::withTrashed()->findOrFail($project->id)->members()->count())->toBe(1);
});

test('project removal forms are outside navigation links and visible before the edit dialog', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $project = Project::create(['number' => 'DELETE/UI/1', 'name' => 'Duplikat "test"', 'status' => 'planned', 'manager_id' => $admin->id]);
    $this->actingAs($admin)->get(route('projects.index'))->assertOk()->assertDontSee('project-delete-form');
    $html = $this->get(route('projects.show', $project))->assertOk()->getContent();
    $dom = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//form[@class="project-delete-form"]/ancestor::a')->length)->toBe(0)
        ->and($xpath->query('//form[@class="project-delete-form"]')->length)->toBe(1);
    $form = $xpath->query('//form[@class="project-delete-form"]')->item(0);
    expect($form->getAttribute('data-confirm'))->toContain('DELETE/UI/1', 'Duplikat "test"');
    $html = $this->get(route('projects.show', $project))->assertOk()->getContent();
    expect(strpos($html, 'class="project-delete-form"'))->toBeLessThan(strpos($html, 'id="project-edit-modal"'));
});

test('role granted project removal cannot bypass project membership and can be revoked from admin', function () {
    $manager = User::factory()->create();
    $member = User::factory()->create();
    $role = Role::findOrCreate('project_remover');
    $role->givePermissionTo(['projects.view', 'projects.delete']);
    $member->assignRole($role);
    $own = Project::create(['number' => 'REMOVE/OWN', 'name' => 'Dostępny', 'status' => 'active', 'manager_id' => $manager->id]);
    $other = Project::create(['number' => 'REMOVE/OTHER', 'name' => 'Niedostępny', 'status' => 'active', 'manager_id' => $manager->id]);
    $own->members()->attach($member);
    $this->actingAs($member)->get(route('projects.show', $own))->assertOk()->assertSee('project-delete-button');
    $this->delete(route('projects.destroy', $other))->assertForbidden();
    $this->assertNotSoftDeleted($other);
    $this->delete(route('projects.destroy', $own))->assertRedirect(route('projects.index'));
    $this->assertSoftDeleted($own);

    $admin = User::factory()->create();
    $admin->assignRole('admin');
    Role::findByName('admin')->revokePermissionTo('projects.delete');
    $this->actingAs($admin->fresh())->get(route('projects.show', $other))->assertOk()->assertDontSee('project-delete-button');
    $this->delete(route('projects.destroy', $other))->assertForbidden();
    expect(Role::findByName('auditor_senior')->hasPermissionTo('projects.delete'))->toBeFalse();
});

test('external project user sees only assigned projects and permitted project tabs', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $external = User::factory()->create();
    $role = Role::findOrCreate('projektant_zewnetrzny');
    $role->givePermissionTo([
        Permission::findOrCreate('projects.view'),
        Permission::findOrCreate('projects.edit'),
        Permission::findOrCreate('projects.schedule.view'),
    ]);
    $external->assignRole($role);

    $visible = Project::create([
        'number' => 'PRJ/EXT/001', 'name' => 'Projekt dostępny dla projektanta',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 50000,
        'created_by' => $admin->id,
    ]);
    $visible->members()->attach([$admin->id, $external->id]);
    $hidden = Project::create([
        'number' => 'PRJ/EXT/002', 'name' => 'Projekt ukryty przed projektantem',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 80000,
        'created_by' => $admin->id,
    ]);
    $hidden->members()->attach($admin);

    $this->actingAs($external)->get(route('projects.index'))
        ->assertOk()
        ->assertSee('Projekt dostępny dla projektanta')
        ->assertDontSee('Projekt ukryty przed projektantem')
        ->assertDontSee('50 000,00 zł');

    $this->actingAs($external)->get(route('projects.show', $visible))
        ->assertOk()
        ->assertSee('Harmonogram')
        ->assertDontSee('Finanse')
        ->assertDontSee('Materiały i usługi')
        ->assertDontSee('Dokumenty projektu')
        ->assertDontSee('50 000,00 zł');

    $this->actingAs($external)->get(route('projects.show', $hidden))->assertForbidden();

    $this->actingAs($external)->put(route('projects.update', $visible), [
        'number' => $visible->number,
        'name' => 'Projekt dostępny po edycji',
        'manager_id' => $admin->id,
        'member_ids' => [$external->id],
        'status' => 'active',
    ])->assertRedirect(route('projects.show', $visible));

    expect((float) $visible->refresh()->contract_value)->toBe(50000.0);
});

test('assigned user with schedule management can add gantt tasks without project edit permission', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $scheduler = User::factory()->create();
    $outsider = User::factory()->create();
    $role = Role::findOrCreate('planista_gantta');
    $role->givePermissionTo([
        Permission::findOrCreate('projects.view'),
        Permission::findOrCreate('projects.schedule.manage'),
    ]);
    $scheduler->assignRole($role);
    $project = Project::create([
        'number' => 'PRJ/GANTT/ROLE', 'name' => 'Harmonogram planisty',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 0,
        'created_by' => $admin->id,
    ]);
    $project->members()->attach([$admin->id, $scheduler->id]);
    $foreignProject = Project::create([
        'number' => 'PRJ/GANTT/FOREIGN', 'name' => 'Obcy harmonogram',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 0,
        'created_by' => $admin->id,
    ]);
    $foreignProject->members()->attach($admin);

    $this->actingAs($scheduler)->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('id="gantt-add-task"', false)
        ->assertSee('id="gantt-task-modal"', false)
        ->assertSee('progress-11-25', false)->assertSee('progress-26-50', false)
        ->assertSee('progress-51-75', false)->assertSee('progress-76-99', false)
        ->assertSee('progress-100', false)->assertSee('overflow-x:hidden', false)
        ->assertSee('Kolor według postępu')->assertSee('applyGanttProgressColors', false);

    $taskData = [
        'title' => 'Zadanie dodane przez planistę', 'start_date' => '2026-08-24',
        'due_date' => '2026-08-26', 'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
    ];
    $this->actingAs($scheduler)->post(route('projects.tasks.store', $project), $taskData)
        ->assertSessionHas('success');
    $this->assertDatabaseHas('tasks', ['project_id' => $project->id, 'title' => $taskData['title']]);

    $this->actingAs($scheduler)->post(route('projects.tasks.store', $project), array_merge($taskData, [
        'title' => 'Zadanie dla osoby spoza projektu',
        'assigned_to' => $outsider->id,
    ]))->assertSessionHasErrors('assigned_to');
    $this->assertDatabaseMissing('tasks', ['project_id' => $project->id, 'title' => 'Zadanie dla osoby spoza projektu']);

    $this->actingAs($scheduler)->post(route('projects.tasks.store', $foreignProject), $taskData)
        ->assertForbidden();
});

test('project role can see material prices without seeing service prices', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $viewer = User::factory()->create();
    $role = Role::findOrCreate('materialowiec_zewnetrzny');
    $role->givePermissionTo([
        Permission::findOrCreate('system.full_access'),
        Permission::findOrCreate('projects.view'),
        Permission::findOrCreate('projects.edit'),
        Permission::findOrCreate('projects.requirements.view'),
        Permission::findOrCreate('projects.requirements.manage'),
        Permission::findOrCreate('projects.requirements.material_prices.view'),
    ]);
    $viewer->assignRole($role);
    $project = Project::create([
        'number' => 'PRJ/CENY/001', 'name' => 'Projekt z oddzielnymi cenami',
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 100000,
        'created_by' => $admin->id,
    ]);
    $project->members()->attach([$admin->id, $viewer->id]);
    ProjectRequirement::create([
        'project_id' => $project->id, 'type' => 'material', 'name' => 'Materiał z widoczną ceną',
        'quantity' => 1, 'unit' => 'szt.', 'estimated_cost' => 1234.56, 'supplier' => 'Dostawca materiałów', 'status' => 'planned',
        'created_by' => $admin->id,
    ]);
    $service = ProjectRequirement::create([
        'project_id' => $project->id, 'type' => 'service', 'name' => 'Usługa z ukrytą ceną',
        'quantity' => 1, 'unit' => 'usł.', 'estimated_cost' => 9876.54, 'supplier' => 'Firma usługowa', 'status' => 'planned',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($viewer)->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('Materiał z widoczną ceną')
        ->assertSee('1 234,56 zł')
        ->assertSee('Dostawca materiałów · 1 poz.')
        ->assertSee('data-requirement-summary="planned"', false)
        ->assertSee('data-supplier="Dostawca materiałów"', false)
        ->assertSee('data-requirement-status="planned"', false)
        ->assertSee('Usługa z ukrytą ceną')
        ->assertSee('Brak dostępu')
        ->assertSee('Podsumowanie obejmuje wyłącznie ceny materiałów')
        ->assertDontSee('Firma usługowa · 1 poz.')
        ->assertDontSee('9 876,54 zł');

    $this->actingAs($viewer)->patch(route('projects.requirements.update', [$project, $service]), [
        'type' => 'service', 'name' => $service->name, 'quantity' => 1, 'unit' => 'usł.',
        'unit_cost' => 1, 'status' => 'planned',
    ])->assertRedirect();

    expect((float) $service->refresh()->estimated_cost)->toBe(9876.54);
});

test('project editor changes an internal project into a client project', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $client = Company::create(['name' => 'Klient przypisany', 'company_type' => 'client']);
    $supplier = Company::create(['name' => 'Dostawca niedozwolony', 'company_type' => 'supplier']);
    $project = Project::create([
        'number' => 'PRJ/2026/EDIT', 'name' => 'Projekt wewnętrzny', 'manager_id' => $admin->id,
        'status' => 'planned', 'contract_value' => 10000, 'created_by' => $admin->id,
    ]);
    $project->members()->attach($admin);
    $task = $project->tasks()->create([
        'title' => 'Zadanie projektu', 'assigned_to' => $admin->id, 'created_by' => $admin->id,
        'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
        'start_date' => '2026-08-10', 'due_date' => '2026-08-12', 'project_position' => 1,
    ]);

    $this->actingAs($admin)->get(route('projects.show', $project))
        ->assertOk()
        ->assertSee('Edytuj projekt')
        ->assertSee("document.getElementById('project-edit-modal').classList.add('open')", false)
        ->assertSee('Projekt dla klienta: Klient przypisany');

    $this->actingAs($admin)->put(route('projects.update', $project), [
        'number' => $project->number, 'name' => 'Projekt klienta', 'company_id' => $client->id,
        'manager_id' => $admin->id, 'member_ids' => [$admin->id], 'status' => 'active',
        'start_date' => '2026-08-10', 'end_date' => '2026-09-30', 'contract_value' => 15000,
        'description' => 'Projekt zmieniony z wewnętrznego.',
    ])->assertRedirect(route('projects.show', $project));

    expect($project->refresh()->company_id)->toBe($client->id)
        ->and($project->name)->toBe('Projekt klienta')
        ->and($task->refresh()->company_id)->toBe($client->id);

    $this->actingAs($admin)->put(route('projects.update', $project), [
        'number' => $project->number, 'name' => $project->name, 'company_id' => $supplier->id,
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 15000,
    ])->assertSessionHasErrors(['company_id'], null, 'projectEdit');
});

test('project manager manages schedule tasks finances and requirements', function () {
    $this->travelTo(Carbon::parse('2026-01-01')); // Exercise planned-date edits/imports before elapsed delays begin.
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/002', 'name' => 'Projekt testowy', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 100000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);

    $this->actingAs($manager)->post(route('projects.tasks.store', $project), [
        'title' => 'Zamontować rozdzielnię', 'assigned_to' => $manager->id,
        'start_date' => '2026-08-02', 'due_date' => '2026-08-10',
        'status' => 'todo', 'priority' => 'high', 'progress' => 0,
    ])->assertSessionHas('success');
    $task = $project->tasks()->firstOrFail();
    $this->actingAs($manager)->post(route('projects.tasks.store', $project), [
        'title' => 'Uruchomić instalację', 'assigned_to' => $manager->id,
        'depends_on_task_id' => $task->id, 'start_date' => '2026-08-11', 'due_date' => '2026-08-15',
        'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
    ])->assertSessionHas('success');
    $dependentTask = $project->tasks()->where('title', 'Uruchomić instalację')->firstOrFail();
    $this->actingAs($manager)->post(route('projects.tasks.store', $project), [
        'title' => 'Odbiór końcowy', 'assigned_to' => $manager->id,
        'depends_on_task_id' => $dependentTask->id, 'start_date' => '2026-08-16', 'due_date' => '2026-08-20',
        'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
    ])->assertSessionHas('success');
    $this->actingAs($manager)->patchJson(route('projects.tasks.update', [$project, $task]), [
        'start_date' => '2026-08-04', 'due_date' => '2026-08-14', 'progress' => 40,
    ])->assertOk()->assertJsonPath('status', 'in_progress');
    expect($dependentTask->refresh()->start_date->format('Y-m-d'))->toBe('2026-08-15')
        ->and($project->tasks()->where('title', 'Odbiór końcowy')->first()->start_date->format('Y-m-d'))->toBe('2026-08-20');
    $this->actingAs($manager)->patchJson(route('projects.tasks.update', [$project, $task]), [
        'depends_on_task_id' => $dependentTask->id, 'progress' => 40,
    ])->assertUnprocessable();
    $finalTask = $project->tasks()->where('title', 'Odbiór końcowy')->firstOrFail();
    $this->actingAs($manager)->postJson(route('projects.tasks.reorder', $project), [
        'order' => [$finalTask->id, $dependentTask->id, $task->id],
    ])->assertOk();
    expect($project->tasks()->pluck('id')->all())->toBe([$finalTask->id, $dependentTask->id, $task->id]);
    $this->actingAs($manager)->post(route('projects.finances.store', $project), [
        'type' => 'invoice', 'name' => 'Faktura zaliczkowa', 'entry_date' => '2026-08-05',
        'amount' => 30000, 'status' => 'issued',
    ])->assertSessionHas('success');
    $this->actingAs($manager)->post(route('projects.finances.store', $project), [
        'type' => 'cost', 'name' => 'Materiały', 'entry_date' => '2026-08-06',
        'amount' => 12000, 'status' => 'paid',
    ])->assertSessionHas('success');
    $this->actingAs($manager)->post(route('projects.requirements.store', $project), [
        'type' => 'material', 'name' => 'Przewód', 'quantity' => 100, 'unit' => 'm',
        'estimated_cost' => 2500, 'status' => 'requested',
    ])->assertSessionHas('success');

    expect($project->refresh()->tasks)->toHaveCount(3)
        ->and($task->refresh()->status)->toBe('in_progress')
        ->and($task->start_date->format('Y-m-d'))->toBe('2026-08-04')
        ->and($project->requirements)->toHaveCount(1)
        ->and($project->totalInvoiced())->toBe(30000.0)
        ->and($project->totalCosts())->toBe(12000.0)
        ->and($project->result())->toBe(18000.0);

    $publicUrl = $this->actingAs($manager)->postJson(route('projects.public-gantt.generate', $project))
        ->assertOk()->json('url');
    auth()->logout();
    $this->get($publicUrl)->assertOk()->assertSee('Publiczny harmonogram projektu')
        ->assertSee('js/project-gantt-colors.js', false)
        ->assertSee('ProjectGanttColors.progressClass', false)
        ->assertSee('ProjectGanttColors.apply', false)
        ->assertSee('readonly:true', false);
});

test('client invoices use issued group without supplier and display million amounts in one line', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $supplier = Company::create(['name' => 'Dostawca testowy', 'company_type' => 'supplier']);
    $client = Company::create(['name' => 'Klient wyszukiwarki', 'company_type' => 'client', 'status' => 'active']);
    $project = Project::create([
        'number' => 'PRJ/2026/INVOICE', 'name' => 'Faktury klienta', 'manager_id' => $admin->id,
        'company_id' => $client->id, 'status' => 'active', 'contract_value' => 5000000, 'created_by' => $admin->id,
    ]);
    $wrongGroup = $project->financeGroups()->create(['name' => 'Koszty obce']);

    $this->actingAs($admin)->post(route('projects.finances.store', $project), [
        'type' => 'invoice',
        'name' => 'Faktura końcowa',
        'document_number' => 'FV/2026/99',
        'supplier' => 'Nie powinien pozostać',
        'supplier_company_id' => $supplier->id,
        'finance_group_id' => $wrongGroup->id,
        'entry_date' => '2026-08-24',
        'amount' => 3120000,
        'status' => 'issued',
    ])->assertSessionHas('success');

    $invoice = $project->financialEntries()->firstOrFail();
    expect($invoice->supplier)->toBeNull()
        ->and($invoice->supplier_company_id)->toBeNull()
        ->and($invoice->financeGroup?->name)->toBe('Wystawione');

    $this->actingAs($admin)
        ->get(route('projects.show', ['project' => $project, 'tab' => 'finances']))
        ->assertOk()
        ->assertSee('3 120 000,00 zł')
        ->assertSee('finance-amount-column', false)
        ->assertSee('id="finance-live-search"', false)
        ->assertSee('id="finance-search-count"', false)
        ->assertSee('Suma:')
        ->assertSee('data-finance-sort="date"', false)
        ->assertSee('data-finance-sort="amount"', false)
        ->assertSee('data-finance-sort-status="Wystawiona / zaksięgowana"', false)
        ->assertSee('data-finance-search="Klient wyszukiwarki', false)
        ->assertSee('data-finance-status-search="issued Wystawiona / zaksięgowana"', false)
        ->assertSee('data-finance-supplier-field', false)
        ->assertSee('Faktury dla klienta trafią automatycznie do grupy „Wystawione”.');
});

test('finance and requirement statuses are saved through background endpoints', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/ASYNC', 'name' => 'Statusy bez przeładowania', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 50000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);
    $entry = $project->financialEntries()->create([
        'type' => 'cost', 'name' => 'Koszt planowany', 'entry_date' => '2026-08-10',
        'amount' => 1200, 'status' => 'planned', 'created_by' => $manager->id,
    ]);
    $requirement = $project->requirements()->create([
        'type' => 'material', 'name' => 'Pompa', 'quantity' => 1, 'unit' => 'szt.',
        'estimated_cost' => 3000, 'status' => 'requested', 'created_by' => $manager->id,
    ]);

    $this->actingAs($manager)
        ->patchJson(route('projects.finances.status', [$project, $entry]), ['status' => 'paid'])
        ->assertOk()
        ->assertJsonPath('status', 'paid')
        ->assertJsonPath('summary.costs', 1200);
    $this->actingAs($manager)
        ->patchJson(route('projects.requirements.status', [$project, $requirement]), ['status' => 'ordered'])
        ->assertOk()
        ->assertJsonPath('status', 'ordered')
        ->assertJsonPath('committed_requirements', 3000);

    expect($entry->refresh()->status)->toBe('paid')
        ->and($requirement->refresh()->status)->toBe('ordered');

    foreach (['purchased', 'completed', 'purchased', 'in_progress'] as $status) {
        $this->actingAs($manager)
            ->patchJson(route('projects.requirements.status', [$project, $requirement]), ['status' => $status])
            ->assertOk()
            ->assertJsonPath('status', $status)
            ->assertJsonPath('financial_entry', null)
            ->assertJsonPath('removed_financial_entry_id', null)
            ->assertJsonPath('summary.costs', 1200);
        expect($requirement->refresh()->status)->toBe($status)
            ->and($requirement->financialEntry()->exists())->toBeFalse()
            ->and($project->requirements()->whereKey($requirement)->exists())->toBeTrue()
            ->and($project->financialEntries()->whereKey($entry)->exists())->toBeTrue();
    }

    $this->actingAs($manager)
        ->patchJson(route('projects.requirements.status', [$project, $requirement]), ['status' => 'planned'])
        ->assertOk()
        ->assertJsonPath('status', 'planned')
        ->assertJsonPath('planned_requirements', 3000)
        ->assertJsonPath('planned_requirement_entry.amount', 3000)
        ->assertJsonPath('summary.costs', 1200)
        ->assertJsonPath('summary.planned_costs', 3000);
    expect($requirement->refresh()->status)->toBe('planned')
        ->and($project->refresh()->plannedCosts())->toBe(3000.0)
        ->and($project->financialEntries()->where('project_requirement_id', $requirement->id)->count())->toBe(0);

    $this->actingAs($manager)
        ->get(route('projects.show', ['project' => $project, 'tab' => 'finances']))
        ->assertOk()
        ->assertSee('project-async-status', false)
        ->assertSee(route('projects.finances.status', [$project, $entry]), false)
        ->assertSee(route('projects.requirements.status', [$project, $requirement]), false)
        ->assertSee('js/finance-cashflow.js', false)
        ->assertSee('window.createFinanceCashflow(projectFinanceItems, projectContractValue)', false);
});

test('legacy automatic material costs stay archived and never affect project finances', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/LEGACY', 'name' => 'Koszty materiałów', 'manager_id' => $manager->id,
        'status' => 'active', 'created_by' => $manager->id,
    ]);
    $requirement = $project->requirements()->create([
        'type' => 'material', 'name' => 'Pompa', 'quantity' => 1, 'unit' => 'szt.',
        'estimated_cost' => 299.40, 'status' => 'purchased', 'created_by' => $manager->id,
    ]);
    $legacy = ProjectFinancialEntry::create([
        'project_id' => $project->id, 'project_requirement_id' => $requirement->id,
        'type' => 'cost', 'name' => 'Dawny automatyczny koszt', 'entry_date' => '2026-08-11',
        'amount' => 299.40, 'status' => 'issued', 'source' => 'requirement',
    ]);
    $manual = $project->financialEntries()->create([
        'type' => 'cost', 'name' => 'Rzeczywista faktura kosztowa', 'entry_date' => '2026-08-11',
        'amount' => 250, 'status' => 'paid', 'source' => 'manual',
    ]);
    $imported = $project->financialEntries()->create([
        'type' => 'cost', 'name' => 'Koszt z importu', 'entry_date' => '2026-08-11',
        'amount' => 50, 'status' => 'issued', 'source' => 'excel_import',
    ]);
    expect($project->refresh()->totalCosts())->toBe(300.0)
        ->and($project->financialEntries()->count())->toBe(2);
    $this->actingAs($manager)->get(route('projects.show', ['project' => $project, 'tab' => 'finances']))
        ->assertOk()->assertDontSee('Dawny automatyczny koszt')->assertSee('Rzeczywista faktura kosztowa');
    $this->patchJson(route('projects.requirements.status', [$project, $requirement]), ['status' => 'completed'])
        ->assertOk()->assertJsonPath('financial_entry', null)
        ->assertJsonPath('removed_financial_entry_id', $legacy->id)->assertJsonPath('summary.costs', 300);
    $requirement->refresh()->update(['estimated_cost' => 999]);
    expect((float) $legacy->refresh()->amount)->toBe(299.40);
    $this->delete(route('projects.requirements.destroy', [$project, $requirement]))->assertRedirect();
    expect(ProjectFinancialEntry::whereKey($legacy->id)->exists())->toBeTrue()
        ->and($legacy->refresh()->project_requirement_id)->toBeNull()
        ->and($manual->fresh())->not->toBeNull()
        ->and($imported->fresh())->not->toBeNull()
        ->and($project->refresh()->totalCosts())->toBe(300.0);
});

test('material and service changes never create costs or overwrite independently recorded invoices', function () {
    $manager = User::factory()->create();
    $project = Project::create(['number' => 'PRJ/SEPARATE', 'name' => 'Oddzielne rozliczenie', 'status' => 'active', 'manager_id' => $manager->id]);
    foreach (['material', 'service'] as $type) {
        foreach (['purchased', 'completed'] as $status) {
            $requirement = $project->requirements()->create([
                'type' => $type, 'name' => 'Pozycja', 'quantity' => 1, 'unit' => 'szt.',
                'estimated_cost' => 1000, 'status' => $status, 'created_by' => $manager->id,
            ]);
            expect($requirement->financialEntry()->exists())->toBeFalse();
            $entry = $project->financialEntries()->create([
                'project_requirement_id' => $requirement->id, 'type' => 'cost', 'name' => 'Faktura rzeczywista',
                'amount' => 800, 'status' => 'paid', 'source' => 'manual', 'entry_date' => '2026-08-12',
            ]);
            $original = $entry->refresh()->getAttributes();
            $requirement->update(['status' => 'planned', 'estimated_cost' => 9999, 'name' => 'Zmieniona nazwa']);
            expect($entry->refresh()->getAttributes())->toBe($original);
            $requirement->update(['status' => 'completed']);
            expect($entry->refresh()->getAttributes())->toBe($original);
        }
    }
    expect($project->refresh()->financialEntries()->count())->toBe(4)
        ->and($project->totalCosts())->toBe(3200.0)
        ->and($project->plannedCosts())->toBe(0.0);
});

test('project manager bulk deletes selected gantt tasks only', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/BULK', 'name' => 'Usuwanie grupowe', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);
    $first = $project->tasks()->create([
        'title' => 'Pierwsze', 'created_by' => $manager->id, 'status' => 'todo', 'priority' => 'medium',
        'progress' => 0, 'start_date' => '2026-08-01', 'due_date' => '2026-08-02', 'project_position' => 0,
    ]);
    $remaining = $project->tasks()->create([
        'title' => 'Pozostające', 'created_by' => $manager->id, 'depends_on_task_id' => $first->id,
        'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
        'start_date' => '2026-08-03', 'due_date' => '2026-08-04', 'project_position' => 1,
    ]);
    $last = $project->tasks()->create([
        'title' => 'Ostatnie', 'created_by' => $manager->id, 'status' => 'todo', 'priority' => 'medium',
        'progress' => 0, 'start_date' => '2026-08-05', 'due_date' => '2026-08-06', 'project_position' => 2,
    ]);

    $this->actingAs($manager)->deleteJson(route('projects.tasks.bulk-destroy', $project), [
        'task_ids' => [$first->id, $last->id],
    ])->assertOk()->assertJsonPath('deleted', 2);

    expect($project->tasks()->pluck('id')->all())->toBe([$remaining->id])
        ->and($remaining->refresh()->depends_on_task_id)->toBeNull()
        ->and($remaining->project_position)->toBe(0);

    $otherProject = Project::create([
        'number' => 'PRJ/2026/OTHER', 'name' => 'Inny projekt', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $foreignTask = $otherProject->tasks()->create([
        'title' => 'Obce zadanie', 'created_by' => $manager->id, 'status' => 'todo', 'priority' => 'medium',
        'progress' => 0, 'start_date' => '2026-08-01', 'due_date' => '2026-08-02', 'project_position' => 0,
    ]);
    $this->actingAs($manager)->deleteJson(route('projects.tasks.bulk-destroy', $project), [
        'task_ids' => [$remaining->id, $foreignTask->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('task_ids');
    expect($project->tasks()->whereKey($remaining)->exists())->toBeTrue()
        ->and($otherProject->tasks()->whereKey($foreignTask)->exists())->toBeTrue();
});

test('project manager performs bulk actions on selected requirements only', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $member = User::factory()->create();
    $supplier = Company::create([
        'name' => 'Dostawca grupowy', 'nip' => '9876543210', 'company_type' => 'supplier', 'status' => 'active',
    ]);
    $project = Project::create([
        'number' => 'PRJ/2026/REQ-BULK', 'name' => 'Grupowe materiały', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 25000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($member);
    $requirements = collect(['Pompa', 'Zawór', 'Montaż'])->map(fn ($name, $index) => $project->requirements()->create([
        'type' => $index === 2 ? 'service' : 'material', 'name' => $name, 'quantity' => 1, 'unit' => 'szt.',
        'estimated_cost' => 1000 + ($index * 500), 'status' => 'requested', 'created_by' => $manager->id,
    ]));

    $this->actingAs($manager)->get(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertOk()
        ->assertSee('requirements-select-all', false)
        ->assertSee(route('projects.requirements.bulk', $project), false)
        ->assertSee('Zmień dostawcę');

    $selectedIds = [$requirements[0]->id, $requirements[1]->id];
    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'set_supplier', 'supplier_company_id' => $supplier->id,
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'requirements']));
    expect($requirements[0]->refresh()->supplier_company_id)->toBe($supplier->id)
        ->and($requirements[1]->refresh()->supplier_company_id)->toBe($supplier->id)
        ->and($requirements[2]->refresh()->supplier_company_id)->toBeNull();

    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'set_responsible', 'responsible_id' => $member->id,
    ])->assertSessionHas('success');
    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'set_needed_by', 'needed_by' => '2026-09-30',
    ])->assertSessionHas('success');
    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'set_technology', 'technology' => 'Zawory',
    ])->assertSessionHas('success');
    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'set_status', 'status' => 'purchased',
    ])->assertSessionHas('success');

    expect($requirements[0]->refresh()->responsible_id)->toBe($member->id)
        ->and($requirements[0]->technology)->toBe('Zawory')
        ->and($requirements[1]->refresh()->technology)->toBe('Zawory')
        ->and($requirements[0]->needed_by->format('Y-m-d'))->toBe('2026-09-30')
        ->and($requirements[0]->status)->toBe('purchased')
        ->and($requirements[1]->refresh()->status)->toBe('purchased')
        ->and($project->financialEntries()->whereIn('project_requirement_id', $selectedIds)->count())->toBe(0);

    $otherProject = Project::create([
        'number' => 'PRJ/2026/REQ-OTHER', 'name' => 'Obcy projekt', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 1000, 'created_by' => $manager->id,
    ]);
    $foreignRequirement = $otherProject->requirements()->create([
        'type' => 'material', 'name' => 'Obca pozycja', 'quantity' => 1, 'status' => 'requested', 'created_by' => $manager->id,
    ]);
    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => [$requirements[2]->id, $foreignRequirement->id], 'action' => 'set_type', 'type' => 'material',
    ])->assertSessionHasErrors('requirement_ids');
    expect($requirements[2]->refresh()->type)->toBe('service');

    $this->actingAs($manager)->post(route('projects.requirements.bulk', $project), [
        'requirement_ids' => $selectedIds, 'action' => 'delete',
    ])->assertSessionHas('success');
    expect($project->requirements()->pluck('id')->all())->toBe([$requirements[2]->id])
        ->and($project->financialEntries()->count())->toBe(0);
});

test('project manager creates and edits a milestone with a single deadline', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/MILESTONE', 'name' => 'Projekt z etapami', 'manager_id' => $manager->id,
        'status' => 'active', 'start_date' => '2026-08-01', 'end_date' => '2026-10-31',
        'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);

    $response = $this->actingAs($manager)->postJson(route('projects.tasks.store', $project), [
        'title' => 'Odbiór etapu pierwszego', 'is_milestone' => true,
        'start_date' => '2026-08-20', 'due_date' => '2026-08-25',
        'status' => 'todo', 'priority' => 'high', 'progress' => 0,
    ])->assertCreated()->assertJsonPath('kind', 'milestone')->assertJsonPath('is_milestone', true);

    $milestone = $project->tasks()->findOrFail($response->json('db_id'));
    expect($milestone->is_milestone)->toBeTrue()
        ->and($milestone->start_date->format('Y-m-d'))->toBe('2026-08-20')
        ->and($milestone->due_date->format('Y-m-d'))->toBe('2026-08-20');

    $this->actingAs($manager)->patchJson(route('projects.tasks.update', [$project, $milestone]), [
        'start_date' => '2026-08-22', 'due_date' => '2026-08-30', 'progress' => 100,
    ])->assertOk()->assertJsonPath('kind', 'milestone');
    expect($milestone->refresh()->due_date->format('Y-m-d'))->toBe('2026-08-22');
    $export = new ProjectGanttExport($project);
    expect($export->headings()[0])->toContain('Typ pozycji')
        ->and($export->array()[0][3])->toBe('Kamień milowy');

    $this->actingAs($manager)->get(route('projects.show', ['project' => $project, 'tab' => 'gantt']))
        ->assertOk()
        ->assertSee('Dodaj kamień milowy')
        ->assertSee('Koniec projektu')
        ->assertSee('projectEndDate', false);
});

test('project manager edits material details and quantities are displayed cleanly', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/MATERIAL', 'name' => 'Projekt materiałowy', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);

    $this->actingAs($manager)->post(route('projects.requirements.store', $project), [
        'type' => 'material', 'name' => 'Pompa Grundfos', 'technology' => 'Pomiary', 'quantity' => 1, 'unit' => '2',
        'unit_cost' => 2500, 'status' => 'requested', 'responsible_id' => $manager->id,
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertSessionHas('success');
    $requirement = $project->requirements()->firstOrFail();
    expect($requirement->unit)->toBe('szt.')
        ->and($requirement->formattedQuantity())->toBe('1')
        ->and($requirement->displayUnit())->toBe('szt.');

    $this->actingAs($manager)->patch(route('projects.requirements.update', [$project, $requirement]), [
        'type' => 'material', 'name' => 'Pompa Grundfos TP', 'technology' => 'Pomiary kotłowni', 'description' => 'Pompa obiegowa',
        'quantity' => 1.5, 'unit' => 'szt.', 'unit_cost' => 2000,
        'needed_by' => '2026-09-15', 'responsible_id' => $manager->id,
        'status' => 'ordered', 'supplier' => 'Dostawca testowy',
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertSessionHas('success');

    expect($requirement->refresh()->name)->toBe('Pompa Grundfos TP')
        ->and($requirement->technology)->toBe('Pomiary kotłowni')
        ->and($requirement->formattedQuantity())->toBe('1,5')
        ->and((float) $requirement->estimated_cost)->toBe(3000.0)
        ->and($requirement->unitCost())->toBe(2000.0)
        ->and($requirement->status)->toBe('ordered')
        ->and($requirement->needed_by->format('Y-m-d'))->toBe('2026-09-15');

    $this->actingAs($manager)->get(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertOk()
        ->assertSee('1,5 szt.')
        ->assertSee('2 000,00 zł / szt.')
        ->assertSee('Wartość: 3 000,00 zł')
        ->assertSee('Łączna wartość zamówienia')
        ->assertSee('Dostawca testowy · 1 poz.')
        ->assertSee('Cena za jednostkę')
        ->assertSee('Planowany budżet')
        ->assertSee('Planowane')
        ->assertSee('Technologia')
        ->assertSee('Pomiary kotłowni')
        ->assertSee('id="requirement-technology"', false)
        ->assertSee('.requirements-table{width:100%;table-layout:auto}', false)
        ->assertSee('.requirements-table .requirement-price-cell{text-align:right;white-space:nowrap;overflow-wrap:normal}', false)
        ->assertDontSee('.requirements-table.with-selection th:nth-child(', false)
        ->assertSee('Edytuj materiał lub usługę')
        ->assertSee('Kopiuj jako nową pozycję')
        ->assertSee('openRequirementModal('.$requirement->id.',true)', false)
        ->assertSee("copy?'Kopiuj materiał lub usługę'", false)
        ->assertSee('Import z Excela')
        ->assertDontSee('Import z PDF')
        ->assertSee('requirements-live-search', false)
        ->assertSee('data-requirement-search=', false)
        ->assertSee('id="requirement-quantity" value="1"', false)
        ->assertSee('requirementQuantityUsesWholePieces', false)
        ->assertSee('modalBackdropGuard', false);
});

test('requirements excel import recognizes flexible columns matches relations and skips duplicates', function () {
    $manager = User::factory()->create(['name' => 'Kierownik Importu', 'email' => 'kierownik.importu@example.test']);
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/REQ-IMPORT', 'name' => 'Import materiałów', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 50000, 'created_by' => $manager->id,
    ]);
    $project->members()->attach($manager);
    $supplier = Company::create([
        'name' => 'Hurtownia Techniczna', 'nip' => '1234567890', 'company_type' => 'supplier', 'status' => 'active',
    ]);

    $this->actingAs($manager)
        ->get(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertOk()
        ->assertSee('Importuj materiały i usługi z Excela')
        ->assertSee('Pobierz wzór Excel');

    expect((new ProjectRequirementsTemplateExport)->headings()[0])->toContain('Technologia', 'Grupa');

    $this->actingAs($manager)
        ->get(route('projects.requirements.template', $project))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([
        ['Zestawienie zakupów dla projektu'],
        ['Wygenerowano', '10.08.2026'],
        [],
        ['Typ pozycji', 'Nazwa materiału / usługi', 'Technologia', 'Ilość zamawiana', 'J.m.', 'Cena', 'Termin dostawy', 'Stan', 'Kontrahent', 'NIP dostawcy', 'E-mail odpowiedzialnego', 'Uwagi', 'Grupa'],
        ['Materiał', 'Pompa obiegowa', 'Pomiary', '2,5', 'szt.', '1 200,50 zł', '31.08.2026', 'Zamówione', 'Inna pisownia dostawcy', '123-456-78-90', $manager->email, 'Pompy do kotłowni', 'Armatura'],
        ['Usługa', 'Montaż pomp', 'Pompy', 1, 'usł.', 850, '2026-09-02', 'W realizacji', 'Firma spoza CRM', null, 'brak@example.test', 'Montaż i rozruch'],
        ['Materiał', 'Filtr do wyceny', 'Uzdatnianie', 3, 'szt.', 100, '2026-09-10', 'Planowane', null, null, null, 'Budżet wstępny'],
        ['Materiał', null, 'Zawory', 5, 'szt.', 100, null, null, null, null, null, 'Wiersz bez nazwy'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'project-requirements-');
    (new Xlsx($spreadsheet))->save($path);
    $upload = fn () => new UploadedFile($path, 'materialy.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $firstResponse = $this->actingAs($manager)->post(route('projects.requirements.import', $project), [
        'file' => $upload(),
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertSessionHas('requirements_import_report');

    $report = $firstResponse->getSession()->get('requirements_import_report');
    $pump = $project->requirements()->where('name', 'Pompa obiegowa')->firstOrFail();
    $service = $project->requirements()->where('name', 'Montaż pomp')->firstOrFail();
    $planned = $project->requirements()->where('name', 'Filtr do wyceny')->firstOrFail();
    expect($report['inserted'])->toBe(3)
        ->and($report['duplicates'])->toBe(0)
        ->and($report['invalid'])->toBe(1)
        ->and($report['unassigned'])->toBe(1)
        ->and($report['unmatched_suppliers'])->toBe(1)
        ->and($pump->supplier_company_id)->toBe($supplier->id)
        ->and($pump->technology)->toBe('Pomiary')
        ->and($pump->group_name)->toBe('Armatura')
        ->and((float) $pump->quantity)->toBe(2.5)
        ->and((float) $pump->estimated_cost)->toBe(3001.25)
        ->and($pump->status)->toBe('ordered')
        ->and($pump->responsible_id)->toBe($manager->id)
        ->and($service->type)->toBe('service')
        ->and($service->status)->toBe('in_progress')
        ->and($planned->status)->toBe('planned')
        ->and((float) $planned->estimated_cost)->toBe(300.0);

    $secondResponse = $this->actingAs($manager)->post(route('projects.requirements.import', $project), [
        'file' => $upload(),
    ])->assertSessionHas('requirements_import_report');
    $secondReport = $secondResponse->getSession()->get('requirements_import_report');
    expect($secondReport['inserted'])->toBe(0)
        ->and($secondReport['duplicates'])->toBe(3)
        ->and($project->requirements()->count())->toBe(3);

    @unlink($path);
});

test('project requirements can be exported for one supplier and selected statuses', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $client = Company::create(['name' => 'Klient eksportu', 'company_type' => 'client', 'status' => 'active']);
    $supplier = Company::create(['name' => 'Dostawca Eksportowy', 'company_type' => 'supplier', 'status' => 'active']);
    $project = Project::create([
        'number' => 'PRJ/2026/EXPORT', 'name' => 'Eksport materiałów', 'company_id' => $client->id,
        'manager_id' => $manager->id, 'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $project->requirements()->create([
        'type' => 'material', 'name' => 'Pompa do zapytania', 'quantity' => 2, 'unit' => 'szt.',
        'estimated_cost' => 2400, 'supplier_company_id' => $supplier->id, 'supplier' => $supplier->name,
        'status' => 'requested', 'created_by' => $manager->id,
    ]);
    $project->requirements()->create([
        'type' => 'material', 'name' => 'Zawór już zamówiony', 'quantity' => 1, 'unit' => 'szt.',
        'estimated_cost' => 900, 'supplier_company_id' => $supplier->id, 'supplier' => $supplier->name,
        'status' => 'ordered', 'created_by' => $manager->id,
    ]);
    $project->requirements()->create([
        'type' => 'service', 'name' => 'Usługa innego dostawcy', 'quantity' => 1, 'unit' => 'usł.',
        'estimated_cost' => 500, 'supplier' => 'Dostawca zewnętrzny', 'status' => 'requested', 'created_by' => $manager->id,
    ]);

    $this->actingAs($manager)
        ->get(route('projects.show', ['project' => $project, 'tab' => 'requirements']))
        ->assertOk()
        ->assertSee('Generuj listę Excel')
        ->assertSee('Dołącz nazwę i numer projektu oraz nazwę klienta')
        ->assertSee(route('projects.requirements.export', $project), false)
        ->assertSee('Dostawca Eksportowy');

    Excel::fake();
    $this->actingAs($manager)->get(route('projects.requirements.export', [
        'project' => $project,
        'document_type' => 'inquiry',
        'supplier_filter' => 'company:'.$supplier->id,
        'statuses' => ['requested'],
    ]))->assertOk();

    $filename = implode('_', [
        'Zapytanie_ofertowe',
        Str::slug($supplier->name, '_'),
        now()->format('Y-m-d'),
    ]).'.xlsx';
    Excel::assertDownloaded($filename, function (ProjectRequirementsListExport $export): bool {
        $rows = $export->array();
        $values = collect($rows)->flatten()->filter()->all();
        $sheet = (new Spreadsheet)->getActiveSheet();
        $export->styles($sheet);

        return in_array('Pompa do zapytania', $values, true)
            && ! in_array('Klient eksportu', $values, true)
            && ! in_array('Eksport materiałów', $values, true)
            && in_array('Dane nieujawnione', $values, true)
            && ! in_array('Zawór już zamówiony', $values, true)
            && ! in_array('Usługa innego dostawcy', $values, true)
            && in_array('Cena oferowana netto', $rows[7], true)
            && str_contains((string) $rows[8][11], 'F8*K8')
            && $sheet->getFreezePane() === 'A8'
            && $sheet->getAutoFilter()->getRange() === 'A7:M8';
    });

    Excel::fake();
    $this->actingAs($manager)->get(route('projects.requirements.export', [
        'project' => $project,
        'document_type' => 'order',
        'supplier_filter' => 'company:'.$supplier->id,
        'all_statuses' => '1',
    ]))->assertOk();

    $orderFilename = implode('_', [
        'Zamowienie',
        Str::slug($supplier->name, '_'),
        now()->format('Y-m-d'),
    ]).'.xlsx';
    Excel::assertDownloaded($orderFilename, function (ProjectRequirementsListExport $export): bool {
        $rows = $export->array();

        return in_array('Cena jednostkowa netto', $rows[7], true)
            && (float) $rows[8][10] === 1200.0
            && (float) $rows[8][11] === 2400.0;
    });

    Excel::fake();
    $this->actingAs($manager)->get(route('projects.requirements.export', [
        'project' => $project, 'document_type' => 'inquiry', 'supplier_filter' => 'company:'.$supplier->id,
        'statuses' => ['requested'], 'include_project_context' => '1',
    ]))->assertOk();
    $contextFilename = implode('_', ['Zapytanie_ofertowe', Str::slug($project->number, '_'), Str::slug($supplier->name, '_'), now()->format('Y-m-d')]).'.xlsx';
    Excel::assertDownloaded($contextFilename, function (ProjectRequirementsListExport $export) use ($project, $client): bool {
        $values = collect($export->array())->flatten()->filter()->all();

        return in_array($project->number.' — '.$project->name, $values, true)
            && in_array($client->name, $values, true);
    });

    $this->actingAs($manager)->get(route('projects.requirements.export', [
        'project' => $project,
        'document_type' => 'order',
        'supplier_filter' => 'company:'.$supplier->id,
    ]))->assertRedirect()->assertSessionHasErrorsIn('requirementsExport', ['statuses']);
});

test('projects module can be disabled for an application deployment', function () {
    CompanySettings::create([
        'name' => 'Firma bez projektów', 'primary_color' => '#123456',
        'welcome_page_mode' => 'general', 'enabled_modules' => ['dashboard', 'crm'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin)->get(route('projects.index'))->assertForbidden();
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('Projekty');
});

test('client card follows audit and project module visibility', function () {
    CompanySettings::create([
        'name' => 'Firma projektowa', 'primary_color' => '#123456',
        'welcome_page_mode' => 'general', 'enabled_modules' => ['dashboard', 'crm', 'projects'],
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $client = Company::create([
        'name' => 'Klient z projektem', 'company_type' => 'client', 'status' => 'active', 'show_in_dashboard' => true,
    ]);
    $otherClient = Company::create(['name' => 'Inny klient', 'company_type' => 'client', 'status' => 'active']);
    Project::create([
        'number' => 'PRJ/CARD/001', 'name' => 'Projekt widoczny na karcie', 'company_id' => $client->id,
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 42000, 'created_by' => $admin->id,
    ]);
    Project::create([
        'number' => 'PRJ/CARD/002', 'name' => 'Projekt innego klienta', 'company_id' => $otherClient->id,
        'manager_id' => $admin->id, 'status' => 'active', 'contract_value' => 12000, 'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->get(route('companies.show', $client))
        ->assertOk()
        ->assertDontSee('id="tab-btn-audits"', false)
        ->assertDontSee('id="tab-audits"', false)
        ->assertSee('id="tab-btn-projects"', false)
        ->assertSee('id="tab-projects"', false)
        ->assertSee('Projekt widoczny na karcie')
        ->assertDontSee('Projekt innego klienta');

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('data-dashboard-metric="audits"', false)
        ->assertSee('data-dashboard-metric="projects"', false)
        ->assertSee('1 projekt')
        ->assertSee('Aktywne projekty');
});

test('gantt excel can be exported and imported into another project with dependencies', function () {
    $this->travelTo(Carbon::parse('2026-01-01')); // Exercise planned-date edits/imports before elapsed delays begin.
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $source = Project::create([
        'number' => 'PRJ/2026/SOURCE', 'name' => 'Projekt źródłowy', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $firstSourceTask = $source->tasks()->create([
        'title' => 'Przygotowanie', 'assigned_to' => $manager->id, 'created_by' => $manager->id,
        'status' => 'in_progress', 'priority' => 'high', 'progress' => 25,
        'start_date' => '2026-01-10', 'due_date' => '2026-01-12', 'project_position' => 1,
    ]);
    $source->tasks()->create([
        'title' => 'Montaż', 'assigned_to' => $manager->id, 'created_by' => $manager->id,
        'depends_on_task_id' => $firstSourceTask->id, 'status' => 'todo', 'priority' => 'medium', 'progress' => 0,
        'start_date' => '2026-01-13', 'due_date' => '2026-01-15', 'project_position' => 2,
    ]);

    $this->actingAs($manager)->get(route('projects.show', ['project' => $source, 'tab' => 'gantt']))
        ->assertOk()
        ->assertSee('Eksport Excel')
        ->assertSee('Import Excel');

    $this->actingAs($manager)
        ->get(route('projects.gantt.export', $source))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $target = Project::create([
        'number' => 'PRJ/2026/TARGET', 'name' => 'Projekt docelowy', 'manager_id' => $manager->id,
        'status' => 'planned', 'start_date' => '2026-09-01', 'contract_value' => 20000, 'created_by' => $manager->id,
    ]);

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['ID zadania', 'Kolejność', 'Nazwa', 'Data rozpoczęcia', 'Data zakończenia', 'Postęp (%)', 'Status', 'Priorytet', 'Zależne od ID', 'Zależne od', 'E-mail osoby odpowiedzialnej', 'Osoba odpowiedzialna', 'Opis'],
        ['T001', 1, 'Przygotowanie', '2026-01-10', '2026-01-12', 25, 'W trakcie', 'Wysoki', null, null, $manager->email, $manager->name, 'Opis pierwszego zadania'],
        ['T002', 2, 'Montaż', '2026-01-13', '2026-01-15', 0, 'Do zrobienia', 'Średni', 'T001', 'Przygotowanie', $manager->email, $manager->name, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'project-gantt-');
    (new Xlsx($spreadsheet))->save($path);
    $upload = fn () => new UploadedFile($path, 'harmonogram.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $response = $this->actingAs($manager)->post(route('projects.gantt.import', $target), [
        'file' => $upload(),
        'new_start_date' => '2026-09-01',
    ])->assertRedirect(route('projects.show', ['project' => $target, 'tab' => 'gantt']))
        ->assertSessionHas('gantt_import_report');

    $report = $response->getSession()->get('gantt_import_report');
    $importedFirst = $target->tasks()->where('title', 'Przygotowanie')->firstOrFail();
    $importedSecond = $target->tasks()->where('title', 'Montaż')->firstOrFail();
    expect($report['inserted'])->toBe(2)
        ->and($report['duplicates'])->toBe(0)
        ->and($importedFirst->start_date->format('Y-m-d'))->toBe('2026-09-01')
        ->and($importedFirst->due_date->format('Y-m-d'))->toBe('2026-09-03')
        ->and($importedFirst->assigned_to)->toBe($manager->id)
        ->and($importedSecond->start_date->format('Y-m-d'))->toBe('2026-09-04')
        ->and($importedSecond->depends_on_task_id)->toBe($importedFirst->id);

    $secondResponse = $this->actingAs($manager)->post(route('projects.gantt.import', $target), [
        'file' => $upload(),
        'new_start_date' => '2026-09-01',
    ])->assertSessionHas('gantt_import_report');
    $secondReport = $secondResponse->getSession()->get('gantt_import_report');
    expect($secondReport['inserted'])->toBe(0)
        ->and($secondReport['duplicates'])->toBe(2)
        ->and($target->tasks()->count())->toBe(2);

    @unlink($path);
});

test('gantt import accepts the previous export format with dependency names', function () {
    $this->travelTo(Carbon::parse('2026-01-01')); // Exercise planned-date edits/imports before elapsed delays begin.
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/LEGACY', 'name' => 'Import starego formatu', 'manager_id' => $manager->id,
        'status' => 'planned', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['Rodzaj', 'Nazwa', 'Data rozpoczęcia', 'Data zakończenia', 'Czas trwania (dni)', 'Postęp (%)', 'Zależne od', 'Osoba odpowiedzialna', 'Opis'],
        ['Zadanie', 'Etap pierwszy', '2026-10-01', '2026-10-02', 2, 0, null, $manager->name, null],
        ['Zadanie', 'Etap drugi', '2026-10-03', '2026-10-05', 3, 0, 'Etap pierwszy', $manager->name, null],
        ['Kamień milowy', 'Odbiór etapu', '2026-10-06', '2026-10-08', 1, 0, 'Etap drugi', $manager->name, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'project-gantt-legacy-');
    (new Xlsx($spreadsheet))->save($path);

    $this->actingAs($manager)->post(route('projects.gantt.import', $project), [
        'file' => new UploadedFile($path, 'stary-harmonogram.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
    ])->assertSessionHas('gantt_import_report');

    $first = $project->tasks()->where('title', 'Etap pierwszy')->firstOrFail();
    $second = $project->tasks()->where('title', 'Etap drugi')->firstOrFail();
    $milestone = $project->tasks()->where('title', 'Odbiór etapu')->firstOrFail();
    expect($second->depends_on_task_id)->toBe($first->id)
        ->and($first->assigned_to)->toBe($manager->id)
        ->and($milestone->is_milestone)->toBeTrue()
        ->and($milestone->due_date->format('Y-m-d'))->toBe('2026-10-06')
        ->and($milestone->depends_on_task_id)->toBe($second->id)
        ->and($project->tasks()->count())->toBe(3);

    @unlink($path);
});

test('gantt import recognizes dependency column from external schedule and repairs existing tasks', function () {
    $this->travelTo(Carbon::parse('2026-01-01')); // Exercise planned-date edits/imports before elapsed delays begin.
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/EXTERNAL', 'name' => 'Import zewnętrznego harmonogramu', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 10000, 'created_by' => $manager->id,
    ]);
    $first = $project->tasks()->create([
        'title' => 'Podpisanie umowy', 'created_by' => $manager->id, 'status' => 'done', 'priority' => 'medium',
        'progress' => 100, 'start_date' => '2026-06-28', 'due_date' => '2026-07-09', 'project_position' => 0,
    ]);
    $dependent = $project->tasks()->create([
        'title' => 'Czyszczenie wymiennika', 'created_by' => $manager->id, 'status' => 'todo', 'priority' => 'medium',
        'progress' => 0, 'start_date' => '2026-07-23', 'due_date' => '2026-07-31', 'project_position' => 1,
    ]);

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['Nazwa zadania', 'Data rozpoczęcia', 'Data zakończenia', 'Czas trwania (dni)', 'Postęp (%)', 'Zależność od'],
        ['Podpisanie umowy', '28.06.2026', '9.07.2026', 12, 100, 'Brak'],
        ['Czyszczenie wymiennika', '23.07.2026', '31.07.2026', 9, 0, 'Podpisanie umowy'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'project-gantt-external-');
    (new Xlsx($spreadsheet))->save($path);

    $response = $this->actingAs($manager)->post(route('projects.gantt.import', $project), [
        'file' => new UploadedFile($path, 'harmonogram-zewnetrzny.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
    ])->assertSessionHas('gantt_import_report');

    $report = $response->getSession()->get('gantt_import_report');
    expect($report['inserted'])->toBe(0)
        ->and($report['duplicates'])->toBe(2)
        ->and($dependent->refresh()->depends_on_task_id)->toBe($first->id)
        ->and($project->tasks()->count())->toBe(2);

    @unlink($path);
});

test('excel finance import recognizes polish columns and never imports a duplicate twice', function () {
    $manager = User::factory()->create();
    $manager->assignRole('admin');
    $project = Project::create([
        'number' => 'PRJ/2026/FIN', 'name' => 'Import finansów', 'manager_id' => $manager->id,
        'status' => 'active', 'contract_value' => 150000, 'created_by' => $manager->id,
    ]);

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray([
        ['Raport kosztów projektu', 'sierpień 2026'],
        [],
        ['Data księgowania', 'Podmiot', 'Nr dokumentu', 'Kwota netto', 'Opis', 'Status', 'Termin płatności'],
        ['05.08.2026', 'Hurtownia A', 'FV/10/08/2026', 1234.56, 'Materiały elektryczne', 'Opłacona', '20.08.2026'],
        ['06.08.2026', 'Hurtownia A', 'FV/10/08/2026', 1234.56, 'Powtórzony dokument', 'Zaksięgowana', '20.08.2026'],
        ['07.08.2026', 'Usługi B', 'FV/11/08/2026', '2 500,40 zł', 'Montaż', 'Zaksięgowana', null],
        ['błędna data', 'Usługi C', 'FV/12/08/2026', 100, 'Błędny wiersz', null, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'project-finance-');
    (new Xlsx($spreadsheet))->save($path);

    $upload = fn () => new UploadedFile($path, 'koszty.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $firstResponse = $this->actingAs($manager)->post(route('projects.finances.import', $project), [
        'file' => $upload(), 'type' => 'cost', 'new_group_name' => 'Koszty sierpień',
    ])->assertRedirect(route('projects.show', ['project' => $project, 'tab' => 'finances']))
        ->assertSessionHas('finance_import_report');

    $firstReport = $firstResponse->getSession()->get('finance_import_report');
    expect($firstReport['inserted'])->toBe(2)
        ->and($firstReport['duplicates'])->toBe(1)
        ->and($firstReport['invalid'])->toBe(1)
        ->and($project->financialEntries()->count())->toBe(2)
        ->and($project->financialEntries()->sum('amount'))->toBe(3734.96)
        ->and($project->financeGroups()->where('name', 'Koszty sierpień')->exists())->toBeTrue();

    $this->actingAs($manager)->post(route('projects.finances.bulk', $project), [
        'entry_ids' => $project->financialEntries()->pluck('id')->all(), 'action' => 'paid',
    ])->assertSessionHas('success');
    expect($project->financialEntries()->where('status', 'paid')->count())->toBe(2);

    $secondResponse = $this->actingAs($manager)->post(route('projects.finances.import', $project), [
        'file' => $upload(), 'type' => 'cost', 'finance_group_id' => $project->financeGroups()->first()->id,
    ])->assertSessionHas('finance_import_report');
    $secondReport = $secondResponse->getSession()->get('finance_import_report');
    expect($secondReport['inserted'])->toBe(0)
        ->and($secondReport['duplicates'])->toBe(3)
        ->and($project->financialEntries()->count())->toBe(2);

    @unlink($path);
});
