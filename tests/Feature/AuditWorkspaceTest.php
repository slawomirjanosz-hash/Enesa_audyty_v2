<?php

use App\Mail\TaskOverdue;
use App\Models\Audit;
use App\Models\AuditFinancialEntry;
use App\Models\AuditSurvey;
use App\Models\AuditType;
use App\Models\Company;
use App\Models\EnergyPassport;
use App\Models\EnergyPassportTemplate;
use App\Models\IsoImplementationResponse;
use App\Models\IsoSectionDocument;
use App\Models\IsoTrainingVideo;
use App\Models\Task;
use App\Models\User;
use App\Services\IsoContextService;
use Carbon\Carbon;
use Database\Seeders\AuditTypesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function auditManager(): User
{
    $user = User::factory()->create();
    $role = Role::findOrCreate('audit_manager');
    $role->givePermissionTo([Permission::findOrCreate('crm.view'), Permission::findOrCreate('audits.view'), Permission::findOrCreate('audits.manage')]);
    $user->assignRole($role);

    return $user;
}

test('only administrators can delete client ISO documents within their accessible audit', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'Firma z dokumentami', 'company_type' => 'client', 'status' => 'active']);
    $otherCompany = Company::create(['name' => 'Obca firma', 'company_type' => 'client', 'status' => 'active']);
    $type = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $manager = auditManager();
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'ISO/DELETE/1', 'title' => 'Dokumentacja', 'status' => 'draft', 'manager_id' => $manager->id]);
    $audit->members()->attach($manager);
    $audit->surveys()->create(['audit_type_id' => $type->id, 'title' => $type->name, 'status' => 'draft']);
    $makeDocument = function (string $path) use ($audit) {
        Storage::disk('local')->put($path, 'test');

        return IsoSectionDocument::create(['audit_id' => $audit->id, 'section_id' => '4-1', 'scope' => 'client',
            'title' => 'Dokument do usunięcia', 'version_number' => '1.0', 'original_filename' => 'test.pdf',
            'stored_path' => $path, 'mime_type' => 'application/pdf', 'size' => 4, 'content_base64' => base64_encode('test')]);
    };
    $document = $makeDocument('iso-test/delete.pdf');
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company);
    $clientAdmin = User::factory()->create();
    $clientAdmin->assignRole(Role::findOrCreate('client_admin'));
    $clientAdmin->companies()->attach($company, ['is_admin' => true]);
    $foreignAdmin = User::factory()->create();
    $foreignAdmin->assignRole(Role::findOrCreate('client_admin'));
    $foreignAdmin->companies()->attach($otherCompany, ['is_admin' => true]);
    $clientDeleteUrl = route('client.audits.iso-documents.destroy', [$audit, $document]);

    $this->actingAs($client)->get(route('client.audits.show', $audit))->assertOk()->assertDontSee('Usunąć tę wersję dokumentu?');
    $this->actingAs($client)->delete($clientDeleteUrl)->assertForbidden();
    $this->actingAs($manager)->get(route('audits.show', $audit))->assertOk()->assertDontSee('Usunąć tę wersję dokumentu?');
    $this->actingAs($manager)->delete(route('audits.iso-documents.destroy', [$audit, $document]))->assertForbidden();
    $this->actingAs($foreignAdmin)->delete($clientDeleteUrl)->assertNotFound();
    $this->assertDatabaseHas('iso_section_documents', ['id' => $document->id]);
    Storage::disk('local')->assertExists($document->stored_path);

    $template = $makeDocument('iso-test/template.pdf');
    $template->update(['scope' => 'template', 'audit_id' => null]);
    $this->actingAs($clientAdmin)->delete(route('client.audits.iso-documents.destroy', [$audit, $template]))->assertNotFound();
    $this->actingAs($clientAdmin)->get(route('client.audits.show', $audit))->assertOk()->assertSee('Usunąć tę wersję dokumentu?');
    $this->actingAs($clientAdmin)->delete($clientDeleteUrl)->assertRedirect();
    $this->assertDatabaseMissing('iso_section_documents', ['id' => $document->id]);
    Storage::disk('local')->assertMissing($document->stored_path);
    foreach (['admin', 'superadmin'] as $role) {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($role));
        $file = $makeDocument('iso-test/'.$role.'.pdf');
        $this->actingAs($user)->delete(route('audits.iso-documents.destroy', [$audit, $file]))->assertRedirect();
        $this->assertDatabaseMissing('iso_section_documents', ['id' => $file->id]);
    }
});

test('audit is created from company card and opens the dedicated workspace', function () {
    $user = auditManager();
    $type = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $version = $type->versions()->create(['version_number' => 1, 'html_content' => '<p>Wzór</p>', 'is_current' => true, 'created_by' => $user->id]);
    $company = Company::create(['name' => 'Fabryka Audytowana', 'company_type' => 'client', 'status' => 'active']);

    $this->actingAs($user)->get(route('companies.show', $company))
        ->assertOk()->assertSee('Dodaj audyt')->assertSee(route('audits.store'), false);

    $this->actingAs($user)->post(route('audits.store'), [
        'company_id' => $company->id, 'audit_type_id' => $type->id, 'number' => 'AUD/2026/001', 'title' => 'Audyt energetyczny zakładu',
        'manager_id' => $user->id, 'member_ids' => [$user->id], 'status' => 'draft',
        'start_date' => '2026-09-01', 'end_date' => '2026-10-01', 'contract_value' => 25000,
    ])->assertRedirect();

    $audit = Audit::firstOrFail();
    expect($audit->surveys()->count())->toBe(1);
    expect($audit->surveys()->first()->audit_type_id)->toBe($type->id);
    expect($audit->surveys()->first()->audit_type_version_id)->toBe($version->id);
    $this->actingAs($user)->get(route('audits.show', $audit))->assertOk()
        ->assertSee('Harmonogram')->assertSee('Finanse')->assertSee('Dokumenty')
        ->assertSee('Audyty')->assertSee('Paszporty Energetyczne')
        ->assertSee('Edytuj audyt')->assertSee('Osoby przypisane do audytu')
        ->assertSee('id="project-frappe-gantt"', false)->assertSee('Dodaj kamień milowy')
        ->assertSee('Eksport Excel')->assertSee('Import Excel')->assertSee('Otwórz audyt')
        ->assertDontSee('data-audit-tab="iso50001"', false)->assertSee('Wróć do listy audytów');
});

test('other audits are available for analyses without an ISO template and remain scoped to the client', function () {
    $type = AuditType::where('slug', 'audyt-inny')->firstOrFail();
    $this->seed(AuditTypesSeeder::class);
    $this->seed(AuditTypesSeeder::class);
    expect(AuditType::where('slug', 'audyt-inny')->count())->toBe(1);
    $user = auditManager();
    $company = Company::create(['name' => 'Klient analiz', 'company_type' => 'client', 'status' => 'active']);
    $this->actingAs($user)->get(route('companies.show', $company))->assertOk()->assertSee('Audyt Inny');
    $this->post(route('audits.store'), [
        'company_id' => $company->id, 'audit_type_id' => $type->id, 'number' => 'OTHER/1',
        'title' => 'Analiza instalacji', 'manager_id' => $user->id, 'status' => 'draft',
    ])->assertRedirect();
    $audit = Audit::where('number', 'OTHER/1')->firstOrFail();
    $survey = $audit->surveys()->sole();
    expect($survey->audit_type_id)->toBe($type->id);
    expect($survey->audit_type_version_id)->toBeNull();
    $this->get(route('audits.show', $audit))->assertOk()->assertSee('Audyt Inny');

    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company);
    $this->actingAs($client)->get(route('client.audits.show', $audit))->assertOk()->assertSee('Analiza instalacji');
    $outsider = User::factory()->create();
    $outsider->assignRole(Role::findOrCreate('client_user'));
    $this->actingAs($outsider)->get(route('client.audits.show', $audit))->assertNotFound();

    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('superadmin'));
    $this->actingAs($admin)->get(route('audit-types.index'))->assertOk()->assertSee('Audyt Inny');
    $this->get(route('audit-types.show', $type))->assertOk()->assertSee('Audyt Inny');
});

test('creating an audit requires an existing type and does not leave an empty workspace', function () {
    $user = auditManager();
    $company = Company::create(['name' => 'Fabryka', 'company_type' => 'client', 'status' => 'active']);
    $data = ['company_id' => $company->id, 'number' => 'AUD/type', 'title' => 'Audyt', 'manager_id' => $user->id, 'status' => 'draft'];
    $this->actingAs($user)->post(route('audits.store'), $data)->assertSessionHasErrors('audit_type_id', null, 'auditCreate');
    $this->post(route('audits.store'), $data + ['audit_type_id' => 999999])->assertSessionHasErrors('audit_type_id', null, 'auditCreate');
    expect(Audit::where('number', 'AUD/type')->exists())->toBeFalse();
});

test('survey edits stay within their audit and require manage permission', function () {
    $manager = auditManager();
    $company = Company::create(['name' => 'Firma', 'company_type' => 'client', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'AUD/edit', 'title' => 'Audyt', 'status' => 'draft', 'manager_id' => $manager->id]);
    $type = AuditType::firstOrCreate(['slug' => 'other'], ['name' => 'Inny audyt']);
    $survey = $audit->surveys()->create(['audit_type_id' => $type->id, 'title' => $type->name, 'status' => 'draft']);
    $url = route('audits.surveys.update', [$audit, $survey]);
    $this->actingAs($manager)->put($url, ['status' => 'ready', 'notes' => 'Przegląd wykonany'])->assertRedirect();
    expect($survey->fresh()->notes)->toBe('Przegląd wykonany');
    $other = $audit->replicate();
    $other->number = 'AUD/other';
    $other->save();
    $this->put(route('audits.surveys.update', [$other, $survey]), ['status' => 'completed'])->assertNotFound();
    $viewer = User::factory()->create();
    $viewer->assignRole(Role::findOrCreate('employee'));
    $viewer->givePermissionTo(Permission::findOrCreate('audits.view'));
    $this->actingAs($viewer)->put($url, ['status' => 'completed'])->assertForbidden();
    expect($survey->fresh()->status)->toBe('ready');
    $viewer->assignRole(Role::findOrCreate('auditor'));
    $viewer->givePermissionTo(Permission::findOrCreate('audits.manage'));
    $this->put($url, ['status' => 'completed'])->assertForbidden();
});

test('ISO 50001 type opens the dedicated modular workspace', function () {
    $user = auditManager();
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);

    $this->actingAs($user)->get(route('audit-types.show', $isoType))->assertOk()
        ->assertSee('Wstęp o ISO')->assertSee('Filmy szkoleniowe')->assertSee('Przygotowanie wdrożenia')
        ->assertSee('3.1')->assertSee('Decyzja i uzasadnienie biznesowe')
        ->assertSee('4.1')->assertSee('Zrozumienie organizacji i jej kontekstu')
        ->assertSee('4.2')->assertSee('Potrzeby i oczekiwania stron zainteresowanych')
        ->assertSee('4.3')->assertSee('Zakres systemu zarządzania energią')
        ->assertSee('4.4')->assertSee('System zarządzania energią')
        ->assertSee('5.1')->assertSee('Przywództwo i zaangażowanie')
        ->assertSee('6.3')->assertSee('Przegląd energetyczny')
        ->assertSee('7.2')->assertSee('Kompetencje')
        ->assertSee('8.3')->assertSee('Zakupy')
        ->assertSee('9.3')->assertSee('Przegląd zarządzania')
        ->assertSee('10.2')->assertSee('Ciągłe doskonalenie')
        ->assertSee('11.1')->assertSee('Ocena gotowości')
        ->assertSee('Co sprawdzić podczas audytu')->assertSee('Oczekiwane dowody i dokumenty')
        ->assertSee('Zalecany sposób wdrożenia')->assertSee('Typowa pułapka')
        ->assertDontSee('Wersje formularza');
});

test('superadmin manages ISO 50001 training videos stored on YouTube', function () {
    $superadmin = User::factory()->create();
    $superadmin->assignRole(Role::findOrCreate('superadmin'));
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);

    $this->actingAs($superadmin)->post(route('audit-types.training-videos.store', $isoType), [
        'topic' => 'Wprowadzenie do EnMS',
        'description' => 'Najważniejsze zasady systemu zarządzania energią.',
        'youtube_url' => 'https://www.youtube.com/watch?v=example123',
    ])->assertRedirect();

    $video = IsoTrainingVideo::firstOrFail();
    $this->actingAs($superadmin)->put(route('audit-types.training-videos.update', [$isoType, $video]), [
        'topic' => 'EnMS – szkolenie zaktualizowane',
        'description' => 'Nowy opis szkolenia.',
        'youtube_url' => 'https://youtu.be/newVideo456',
    ])->assertRedirect();

    $this->actingAs($superadmin)->get(route('audit-types.show', ['auditType' => $isoType, 'section' => 'training']))
        ->assertOk()->assertSee('EnMS – szkolenie zaktualizowane')->assertSee('Nowy opis szkolenia.')->assertSee('Szukaj po temacie')
        ->assertSee('data-iso-video-search', false)->assertSee('iso-nav-group', false)
        ->assertSee('iso-training-media-button', false)->assertSee('Nr punktu')->assertSee('Prezentacja')
        ->assertSee('https://www.youtube-nocookie.com/embed/newVideo456', false)
        ->assertSee('Otwórz w YouTube')->assertSee('data-video-edit', false);

    $this->actingAs($superadmin)->delete(route('audit-types.training-videos.destroy', [$isoType, $video]))
        ->assertRedirect();
    $this->assertDatabaseMissing('iso_training_videos', ['id' => $video->id]);
});

test('audit workspace stores tasks finances surveys passports and documents outside CRM', function () {
    Storage::fake('local');
    $user = auditManager();
    $company = Company::create(['name' => 'Zakład ISO', 'company_type' => 'client', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'AUD/2026/002', 'title' => 'Audyt ISO', 'manager_id' => $user->id, 'status' => 'in_progress', 'created_by' => $user->id]);
    $audit->members()->attach($user);

    $this->actingAs($user)->post(route('audits.tasks.store', $audit), ['title' => 'Pomiary', 'assigned_to' => $user->id, 'start_date' => '2026-09-01', 'due_date' => '2026-09-03', 'status' => 'todo', 'priority' => 'high', 'progress' => 0])->assertSessionHas('success');
    $this->actingAs($user)->post(route('audits.finances.store', $audit), ['type' => 'cost', 'name' => 'Pomiary elektryczne', 'entry_date' => '2026-09-01', 'amount' => 1500, 'status' => 'planned'])->assertSessionHas('success');
    $task = Task::firstOrFail();
    $this->actingAs($user)->put(route('audits.tasks.update', [$audit, $task]), ['title' => 'Pomiary po zmianie', 'assigned_to' => $user->id, 'start_date' => '2026-09-01', 'due_date' => '2026-09-04', 'status' => 'in_progress', 'priority' => 'medium', 'progress' => 40])->assertSessionHas('success');
    $this->actingAs($user)->patchJson(route('audits.tasks.update', [$audit, $task]), ['progress' => 50])->assertOk()->assertJsonPath('progress', 50);
    $finance = AuditFinancialEntry::firstOrFail();
    $this->actingAs($user)->put(route('audits.finances.update', [$audit, $finance]), ['type' => 'cost', 'name' => 'Pomiary po zmianie', 'entry_date' => '2026-09-01', 'amount' => 1800, 'status' => 'issued'])->assertSessionHas('success');
    $auditType = AuditType::create(['name' => 'Ankieta utrzymania ruchu', 'slug' => 'utrzymanie-ruchu']);
    $this->actingAs($user)->post(route('audits.surveys.store', $audit), ['audit_type_id' => $auditType->id, 'status' => 'draft'])->assertSessionHas('success');
    $template = EnergyPassportTemplate::firstOrFail();
    $this->actingAs($user)->post(route('audits.passports.store', $audit), ['template_id' => $template->id, 'name' => 'Paszport AHU-01', 'asset_identifier' => 'AHU-01'])->assertRedirect();
    $this->actingAs($user)->post(route('audits.documents.store', $audit), ['file' => UploadedFile::fake()->create('protokol.pdf', 20, 'application/pdf')])->assertSessionHas('success');

    expect(Task::firstOrFail()->audit_id)->toBe($audit->id)
        ->and(Task::crm()->count())->toBe(0)
        ->and($task->fresh()->progress)->toBe(50)
        ->and(AuditFinancialEntry::count())->toBe(1)
        ->and((float) $finance->fresh()->amount)->toBe(1800.0)
        ->and(AuditSurvey::firstOrFail()->audit_type_id)->toBe($auditType->id)
        ->and(AuditSurvey::firstOrFail()->title)->toBe($auditType->name)
        ->and(EnergyPassport::firstOrFail()->audit_id)->toBe($audit->id)
        ->and($audit->documents()->count())->toBe(1);
});

test('audit tasks without dates remain visible and can be completed without inventing dates', function () {
    config(['mail.default' => 'smtp', 'mail.from.address' => 'reminders@test.invalid']);
    $user = auditManager();
    $company = Company::create(['name' => 'Missing dates', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'MISSING/1', 'title' => 'Missing dates', 'manager_id' => $user->id, 'status' => 'in_progress']);
    $audit->members()->attach($user);
    $tasks = collect([[null, '2026-08-30'], ['2026-08-01', null], [null, null]])->map(fn ($dates) => $audit->tasks()->create([
        'title' => 'Send questionnaire', 'company_id' => $company->id, 'assigned_to' => $user->id, 'created_by' => $user->id,
        'start_date' => $dates[0], 'due_date' => $dates[1], 'status' => 'todo', 'progress' => 0,
    ]));
    $deleted = $audit->tasks()->create(['title' => 'Deleted task']);
    $deleted->delete();
    $mailHtml = (new TaskOverdue($tasks->take(1)))->render();
    expect(html_entity_decode($mailHtml))->toContain(route('audits.show', ['audit' => $audit, 'tab' => 'schedule', 'task' => $tasks[0]->id]));
    $this->actingAs($user)->get(route('audits.show', ['audit' => $audit, 'tab' => 'schedule']))->assertOk()
        ->assertViewHas('timelineItems', fn ($items) => $items->count() === 3 && $items[0]['start'] === null && $items[1]['end'] === null)
        ->assertSee('Brak pełnych dat');
    $this->travelTo(Carbon::parse('2026-09-16 12:00:00'));
    Mail::fake();
    $this->artisan('tasks:send-overdue-reminders')->assertSuccessful();
    Mail::assertSent(TaskOverdue::class, 1);
    $this->patchJson(route('audits.tasks.update', [$audit, $tasks[0]]), ['progress' => 100])->assertOk()->assertJsonPath('status', 'done')->assertJsonPath('start', null);
    expect($tasks[0]->fresh()->start_date)->toBeNull();
    Mail::fake();
    $this->artisan('tasks:send-overdue-reminders')->assertSuccessful();
    Mail::assertNothingSent();
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company, ['is_admin' => false]);
    $this->actingAs($client)->get(route('client.audits.show', $audit))->assertOk()
        ->assertViewHas('timelineItems', fn ($items) => $items->count() === 3 && $items[0]['start'] === null && $items[1]['end'] === null);
});

test('audit manager can remove single and selected tasks', function () {
    $user = auditManager();
    $company = Company::create(['name' => 'Delete tasks', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'DEL/1', 'title' => 'Delete tasks', 'manager_id' => $user->id, 'status' => 'in_progress']);
    $audit->members()->attach($user);
    $one = $audit->tasks()->create(['title' => 'One']);
    $two = $audit->tasks()->create(['title' => 'Two', 'depends_on_task_id' => $one->id]);
    $this->actingAs($user)->deleteJson(route('audits.tasks.bulk-destroy', $audit), ['task_ids' => [$one->id, $two->id]])->assertOk();
    expect($audit->tasks()->count())->toBe(0);
    $single = $audit->tasks()->create(['title' => 'Single']);
    $this->deleteJson(route('audits.tasks.destroy', [$audit, $single]))->assertSuccessful();
    expect($single->fresh()->trashed())->toBeTrue();
});

test('client sees audits assigned to their company in the client zone', function () {
    $company = Company::create(['name' => 'Klient z audytem', 'company_type' => 'client', 'status' => 'active']);
    $otherCompany = Company::create(['name' => 'Inny klient', 'company_type' => 'client', 'status' => 'active']);
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company, ['is_admin' => false]);
    $clientAudit = Audit::create(['company_id' => $company->id, 'number' => 'AUD/KLIENT/1', 'title' => 'Audyt widoczny dla klienta', 'status' => 'draft', 'contract_value' => 987654.32]);
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $clientAudit->surveys()->create(['audit_type_id' => $isoType->id, 'title' => $isoType->name, 'status' => 'draft']);
    IsoTrainingVideo::create(['topic' => 'Szkolenie widoczne dla klienta', 'youtube_url' => 'https://youtu.be/example123']);
    $otherAudit = Audit::create(['company_id' => $otherCompany->id, 'number' => 'AUD/OBCY/1', 'title' => 'Audyt innej firmy', 'status' => 'draft']);

    $this->actingAs($client)->get(route('client.audits'))->assertOk()
        ->assertSee('Audyt widoczny dla klienta')
        ->assertSee('AUD/KLIENT/1')
        ->assertSee('class="client-audit-open"', false)
        ->assertSee('aria-label="Otwórz audyt: Audyt widoczny dla klienta"', false)
        ->assertDontSee('Audyt innej firmy');
    $this->actingAs($client)->get(route('client.dashboard'))->assertOk()
        ->assertSee(route('client.audits.show', $clientAudit), false);

    $this->actingAs($client)->get(route('client.audits.show', $clientAudit))->assertOk()
        ->assertSee('Harmonogram')->assertSee('Dokumenty')
        ->assertSee('Audyty')->assertSee('Paszporty Energetyczne')
        ->assertSee('ISO 50001')->assertSee('Wstęp o ISO')->assertSee('3.1')->assertSee('4.1')->assertSee('10.2')->assertSee('11.4')
        ->assertSee('Co sprawdzić podczas audytu')->assertSee('Oczekiwane dowody i dokumenty')
        ->assertSee('Szkolenie widoczne dla klienta')->assertDontSee('Dodaj film')
        ->assertSee('data-client-audit-menu', false)->assertSee('Wyjdź do aplikacji')
        ->assertSee(route('client.dashboard'), false)->assertSee('data-client-standard-menu', false)
        ->assertDontSee('>Finanse<', false)->assertDontSee('987 654,32');
    $this->actingAs($client)->get(route('client.audits.show', $otherAudit))->assertNotFound();
});

test('ISO clauses keep separate versioned template and client documentation', function () {
    Storage::fake('local');
    $superadmin = User::factory()->create();
    $superadmin->assignRole(Role::findOrCreate('superadmin'));
    $manager = auditManager();
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $company = Company::create(['name' => 'Zakład z dokumentacją ISO', 'company_type' => 'client', 'status' => 'active']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'ISO/DOC/1', 'title' => 'Wdrożenie ISO', 'manager_id' => $manager->id, 'status' => 'in_progress']);
    $audit->members()->attach($manager);
    $audit->surveys()->create(['audit_type_id' => $isoType->id, 'title' => $isoType->name, 'status' => 'draft']);

    $this->actingAs($superadmin)->post(route('audit-types.iso-documents.store', $isoType), [
        'section_id' => '4-1', 'document_year' => 2026, 'version_number' => '1.0',
        'files' => [UploadedFile::fake()->create('wzor-analizy-kontekstu.docx', 20)],
    ])->assertRedirect(route('audit-types.show', ['auditType' => $isoType, 'section' => '4-1']));

    $this->actingAs($manager)->post(route('audits.iso-documents.store', $audit), [
        'section_id' => '4-1', 'title' => 'Analiza kontekstu zakładu', 'description' => 'Aktualizacja po przeglądzie rocznym.',
        'document_year' => 2027, 'version_number' => '2.0',
        'files' => [UploadedFile::fake()->create('kontekst-klienta.docx', 30)],
    ])->assertRedirect(route('audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '4-1']));

    $template = IsoSectionDocument::where('scope', 'template')->firstOrFail();
    $clientDocument = IsoSectionDocument::where('scope', 'client')->firstOrFail();
    expect($template->audit_id)->toBeNull()
        ->and($clientDocument->audit_id)->toBe($audit->id)
        ->and($clientDocument->document_year)->toBe(2027)
        ->and($clientDocument->version_number)->toBe('2.0');
    Storage::disk('local')->assertExists($template->stored_path);
    Storage::disk('local')->assertExists($clientDocument->stored_path);

    $this->actingAs($manager)->get(route('audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '4-1']))
        ->assertOk()->assertSee('Dokumentacja punktu 4.1')
        ->assertDontSee('<summary>Dokumentacja wzorcowa', false)->assertDontSee('<summary>Dokumentacja klienta', false)
        ->assertSee('iso-doc-box-client', false)->assertSee('iso-doc-box-template', false)
        ->assertSee('Nazwa dokumentu')->assertSee('Data utworzenia')->assertSee('Osoba')->assertSee('Akcje')
        ->assertSee('wzor-analizy-kontekstu')->assertSee('Analiza kontekstu zakładu')->assertSee('2.0');

    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company, ['is_admin' => false]);
    $this->actingAs($client)->get(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '4-1']))
        ->assertOk()->assertSee('wzor-analizy-kontekstu')->assertSee('Analiza kontekstu zakładu')
        ->assertDontSee('Dodaj dokumentację klienta');
    $this->actingAs($client)->get(route('client.audits.iso-documents.templates.download', [$audit, $template]))->assertOk();
    $this->actingAs($client)->get(route('client.audits.iso-documents.download', [$audit, $clientDocument]))->assertOk();

    $otherClient = User::factory()->create();
    $otherClient->assignRole(Role::findOrCreate('client_user'));
    $this->actingAs($otherClient)->get(route('client.audits.iso-documents.download', [$audit, $clientDocument]))->assertNotFound();
});

test('ISO 50001 point 3.1 keeps the template separate and generates client PDF versions', function () {
    Storage::fake('local');
    $company = Company::create(['name' => 'Fabryka ISO 50001', 'company_type' => 'client', 'status' => 'active']);
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company, ['is_admin' => false]);
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'ISO/3.1/1', 'title' => 'Wdrożenie EnMS', 'status' => 'in_progress']);
    $audit->surveys()->create(['audit_type_id' => $isoType->id, 'title' => $isoType->name, 'status' => 'draft']);

    $this->actingAs($client)->get(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '3-1']))
        ->assertOk()->assertSee('Dokument przykładowy')->assertSee('Ankieta do wypełnienia')
        ->assertSee('Bazowy koszt energii i potencjał poprawy')->assertSee('To jest dokument wzorcowy');

    $answers = [
        'analysis_period' => '01.2025–12.2025', 'electricity_cost' => 120000, 'gas_cost' => 30000,
        'other_energy_cost' => 5000, 'total_energy_cost' => 155000, 'improvement_potential' => 8,
        'estimated_savings' => 12400, 'assumptions' => 'Faktury i odczyty liczników.',
    ];
    $this->actingAs($client)->post(route('client.audits.iso50001.responses.pdf', [$audit, '3-1', 'baseline']), ['answers' => $answers])
        ->assertRedirect(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '3-1']));

    $response = IsoImplementationResponse::firstOrFail();
    $document = IsoSectionDocument::where('scope', 'client')->firstOrFail();
    expect($response->audit_id)->toBe($audit->id)
        ->and($response->answers['total_energy_cost'])->toBe(155000)
        ->and($response->generated_at)->not->toBeNull()
        ->and($document->audit_id)->toBe($audit->id)
        ->and($document->section_id)->toBe('3-1')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and($document->content_base64)->not->toBeNull();
    Storage::disk('local')->assertExists($document->stored_path);
    Storage::disk('local')->delete($document->stored_path);
    expect($document->fresh()->contents())->toStartWith('%PDF');

    $this->actingAs($client)->get(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '3-1']))
        ->assertOk()->assertSee('Dokument wygenerowany z ankiety klienta.')->assertSee('1.0')->assertSee('Pobierz');

    $otherClient = User::factory()->create();
    $otherClient->assignRole(Role::findOrCreate('client_user'));
    $this->actingAs($otherClient)->post(route('client.audits.iso50001.responses.pdf', [$audit, '3-1', 'baseline']), ['answers' => $answers])
        ->assertNotFound();
});

test('ISO 50001 point 4.1 provides a context generator with Word and PDF output', function () {
    Storage::fake('local');
    $superadmin = User::factory()->create();
    $superadmin->assignRole(Role::findOrCreate('superadmin'));
    $company = Company::create(['name' => 'Zakład kontekstowy', 'company_type' => 'client', 'status' => 'active']);
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $client->companies()->attach($company, ['is_admin' => false]);
    $isoType = AuditType::firstOrCreate(['slug' => 'iso50001'], ['name' => 'ISO 50001']);
    $audit = Audit::create(['company_id' => $company->id, 'number' => 'ISO/4.1/1', 'title' => 'Kontekst EnMS', 'status' => 'in_progress']);
    $audit->surveys()->create(['audit_type_id' => $isoType->id, 'title' => $isoType->name, 'status' => 'draft']);

    $this->actingAs($superadmin)->post(route('audit-types.training-videos.store', $isoType), [
        'section_id' => '4-1', 'topic' => 'Jak analizować kontekst EnMS',
        'description' => 'Czynniki wewnętrzne, zewnętrzne i wpływ zmian klimatu.',
        'youtube_url' => 'https://www.youtube.com/watch?v=context410',
    ])->assertRedirect(route('audit-types.show', ['auditType' => $isoType, 'section' => '4-1']));

    $this->actingAs($superadmin)->get(route('audit-types.show', ['auditType' => $isoType, 'section' => '4-1']))
        ->assertOk()->assertSee('Film szkoleniowy')->assertSee('Jak analizować kontekst EnMS')
        ->assertSee('Ankieta kontekstu organizacji')->assertSee('D-EnMS-KON-01')
        ->assertSee(route('audit-types.questionnaire-preview', [$isoType, '4-1']), false);

    $this->actingAs($superadmin)->get(route('audit-types.iso50001.context', $isoType))
        ->assertRedirect(route('audit-types.iso50001.library', $isoType));
    $this->actingAs($superadmin)->get(route('audits.iso50001.context.show', $audit))
        ->assertRedirect(route('audits.iso-review.show', $audit));
    $this->actingAs($client)->get(route('client.audits.iso50001.context.show', $audit))
        ->assertRedirect(route('client.audits.iso-review.show', $audit));
    $this->get(route('client.audits.iso-review.show', $audit))->assertOk()
        ->assertSee('Dane o zakładzie')->assertSee('44')->assertSee('Biblioteka 1.3');

    $answers = [
        'facts' => ['organization' => 'Zakład kontekstowy', 'scope' => 'Cały zakład', 'metering' => 'brak', 'scada' => 'nie', 'infrastructure_age' => 20, 'compressed_air' => 'tak', 'energy_manager' => 'nieformalnie', 'consumption_tj' => 100, 'customers_co2' => 'tak'],
        'selected' => ['KTX-WT-01', 'KTX-WT-03', 'KTX-ZT-01'],
        'edits' => ['KTX-WT-01' => 'Własna treść: pomiar A & B <test>.'],
        'swot' => ['strengths' => 'Doświadczony zespół', 'weaknesses' => 'Brak podliczników', 'opportunities' => 'Odzysk ciepła', 'threats' => 'Wzrost cen'],
        'conclusions' => [
            ['finding' => 'Brak danych dla SEU', 'decision' => 'Rozbudować opomiarowanie', 'document' => 'Plan zbierania danych'],
            ['finding' => 'Ryzyko cenowe', 'decision' => 'Monitorować ceny', 'document' => 'Rejestr ryzyk'],
            ['finding' => 'Brak formalnej roli', 'decision' => 'Powołać Energy Managera', 'document' => 'Zarządzenie'],
            ['finding' => 'Wymagania klientów', 'decision' => 'Ustalić raportowanie', 'document' => 'Rejestr stron'],
        ],
    ];
    $this->actingAs($client)->post(route('client.audits.iso50001.context.store', $audit), ['answers' => $answers])
        ->assertRedirect(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '4-1']));
    $this->actingAs($client)->postJson(route('client.audits.iso50001.context.store', $audit), ['answers' => $answers])
        ->assertOk()->assertJsonPath('saved', true);
    $selected = app(IsoContextService::class)->selected(IsoImplementationResponse::firstOrFail()->answers);
    expect(array_column($selected, 'id'))->toContain('KTX-WT-01', 'KTX-ZT-01', 'KTX-ZR-01')
        ->not->toContain('KTX-WT-03', 'KTX-WO-03');
    expect($selected[0]['text'])->toBe('Własna treść: pomiar A & B <test>.');
    $this->actingAs($client)->post(route('client.audits.iso50001.context.pdf-preview', $audit), ['answers' => $answers])
        ->assertOk()->assertHeader('content-type', 'application/pdf')->assertHeader('content-disposition', 'inline; filename="D-EnMS-KON-01_zaklad_kontekstowy.pdf"');
    expect(IsoSectionDocument::count())->toBe(0);
    $this->actingAs($client)->post(route('client.audits.iso50001.context.docx', $audit), ['answers' => $answers])
        ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    $this->actingAs($client)->post(route('client.audits.iso50001.context.pdf', $audit), ['answers' => $answers])
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    $documents = IsoSectionDocument::where('audit_id', $audit->id)->where('section_id', '4-1')->get();
    expect($documents)->toHaveCount(2)
        ->and($documents->pluck('mime_type'))->toContain('application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
        ->and(IsoImplementationResponse::firstOrFail()->answers['facts']['organization'])->toBe('Zakład kontekstowy');
    $documents->each(fn ($document) => Storage::disk('local')->assertExists($document->stored_path));

    $this->actingAs($client)->get(route('client.audits.show', ['audit' => $audit, 'tab' => 'iso50001', 'section' => '4-1']))
        ->assertOk()->assertSee('Jak analizować kontekst EnMS')->assertSee('4.1 Ankieta czynników kontekstowych')
        ->assertSee('Dokument Word wygenerowany z ankiety kontekstu organizacji.')
        ->assertSee('PDF wygenerowany z ankiety kontekstu organizacji.');

    $otherClient = User::factory()->create();
    $otherClient->assignRole(Role::findOrCreate('client_user'));
    $this->actingAs($otherClient)->get(route('client.audits.iso50001.context.show', $audit))->assertNotFound();
    $this->actingAs($otherClient)->postJson(route('client.audits.iso50001.context.store', $audit), ['answers' => $answers])->assertNotFound();
});
