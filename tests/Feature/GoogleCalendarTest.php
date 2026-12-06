<?php

use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\GoogleCalendarConnection;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['services.google_calendar.client_id' => 'client.test', 'services.google_calendar.client_secret' => 'secret.test', 'services.google_calendar.redirect_uri' => 'https://app.example.test/calendar/google/callback']);
    Http::preventStrayRequests();
    $role = Role::findOrCreate('google_calendar_employee');
    $role->givePermissionTo([Permission::findOrCreate('calendar.view'), Permission::findOrCreate('crm.tasks.own.manage')]);
    $this->user = User::factory()->create(['is_active' => true]);
    $this->user->assignRole($role);
    $this->google = app(GoogleCalendarService::class);
});

function googleTestConnection(User $user, array $attributes = []): GoogleCalendarConnection
{
    return GoogleCalendarConnection::create($attributes + ['user_id' => $user->id, 'event_namespace' => (string) Str::uuid(), 'access_token' => 'access.test', 'refresh_token' => 'refresh.test', 'expires_at' => now()->addHour()]);
}

function googleTestMeeting(User $user, array $attributes = []): BoardTask
{
    $entry = new BoardTask;
    $entry->forceFill($attributes + ['assigned_to' => $user->id, 'created_by' => $user->id, 'title' => 'Spotkanie', 'calendar_kind' => 'meeting', 'due_date' => '2026-12-10', 'scheduled_time' => '14:30', 'status' => 'todo', 'revision' => 1])->save();

    return $entry;
}

test('oauth uses per-user single-use state pkce and the narrow calendar scope', function () {
    $response = $this->actingAs($this->user)->post(route('calendar.google.connect'))->assertRedirect();
    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['scope'])->toBe(GoogleCalendarService::SCOPE)->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['redirect_uri'])->toBe('https://app.example.test/calendar/google/callback');
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'access.secret', 'refresh_token' => 'refresh.secret', 'expires_in' => 3600, 'scope' => GoogleCalendarService::SCOPE])]);
    $this->get(route('calendar.google.callback', ['state' => $query['state'], 'code' => 'code.test']))->assertRedirect(route('calendar.google.index'));
    $connection = GoogleCalendarConnection::sole();
    expect($connection->access_token)->toBe('access.secret')->and($connection->refresh_token)->toBe('refresh.secret')
        ->and($connection->toArray())->not->toHaveKeys(['access_token', 'refresh_token']);
    expect(DB::table('google_calendar_connections')->value('refresh_token'))->not->toBe('refresh.secret');
    Http::assertSent(fn ($r) => $r['code_verifier'] && $r['code'] === 'code.test');
    $this->get(route('calendar.google.callback', ['state' => $query['state'], 'code' => 'code.test']))->assertForbidden();
    Http::assertSentCount(1);
});

test('oauth rejects wrong expired and cross-user state without calling google', function (string $case) {
    $this->actingAs($this->user)->post(route('calendar.google.connect'));
    $state = session('google_calendar_oauth');
    if ($case === 'expired') {
        $this->travel(11)->minutes();
    } elseif ($case === 'other-user') {
        $other = User::factory()->create();
        $other->assignRole('google_calendar_employee');
        $this->actingAs($other);
    }
    $this->get(route('calendar.google.callback', ['state' => $case === 'wrong' ? 'wrong' : $state['state'], 'code' => 'test']))->assertForbidden();
    Http::assertNothingSent();
})->with(['wrong', 'expired', 'other-user']);

test('declining google consent leaves no stored credentials', function () {
    $this->actingAs($this->user)->post(route('calendar.google.connect'));
    $this->get(route('calendar.google.callback', ['state' => session('google_calendar_oauth.state'), 'error' => 'access_denied']))->assertRedirect(route('calendar.google.index'));
    expect(GoogleCalendarConnection::count())->toBe(0);
    Http::assertNothingSent();
});

test('only explicitly selected own entries are exported and tokens never appear on the page', function () {
    $connection = googleTestConnection($this->user);
    $own = googleTestMeeting($this->user);
    googleTestMeeting($this->user, ['title' => 'Niewybrane spotkanie']);
    $other = User::factory()->create();
    $foreign = googleTestMeeting($other, ['title' => 'Obce spotkanie']);
    $this->actingAs($this->user)->get(route('calendar.google.index', ['month' => '2026-12']))->assertOk()->assertSee('Niewybrane spotkanie')->assertDontSee('Obce spotkanie')->assertDontSee('access.test')->assertDontSee('refresh.test');
    $this->post(route('calendar.google.select'), ['source_type' => 'meeting', 'source_id' => $foreign->id, 'enabled' => 1])->assertForbidden();
    $this->post(route('calendar.google.select'), ['source_type' => 'meeting', 'source_id' => $own->id, 'enabled' => 1])->assertRedirect();
    Http::fake(['www.googleapis.com/calendar/v3/calendars' => Http::response(['id' => 'calendar.test']), 'www.googleapis.com/calendar/v3/calendars/calendar.test/events*' => Http::response(['id' => 'event.test'])]);
    expect($this->google->sync($connection))->toBeTrue();
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/events') && $r['summary'] === 'Spotkanie' && $r['start']['dateTime'] === '2026-12-10T14:30:00+01:00');
    expect($this->google->sync($connection))->toBeTrue();
    Http::assertSentCount(2);
    $own->update(['title' => 'Zmiana spotkania', 'due_date' => '2026-12-11']);
    expect($this->google->sync($connection))->toBeTrue();
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r['summary'] === 'Zmiana spotkania' && str_starts_with($r['start']['dateTime'], '2026-12-11'));
    $this->post(route('calendar.google.select'), ['source_type' => 'meeting', 'source_id' => $own->id, 'enabled' => 0])->assertRedirect();
    expect($this->google->sync($connection))->toBeTrue()->and($connection->items()->count())->toBe(0);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE');
});

test('revoked assignment removes a mirrored entry instead of continuing to export it', function () {
    $connection = googleTestConnection($this->user, ['calendar_id' => 'calendar.test']);
    $entry = googleTestMeeting($this->user);
    $connection->items()->create(['source_type' => 'meeting', 'source_id' => $entry->id, 'event_id' => 'previous']);
    $entry->update(['assigned_to' => User::factory()->create()->id]);
    Http::fake(['www.googleapis.com/*' => Http::response([], 204)]);
    expect($this->google->sync($connection))->toBeTrue()->and($connection->items()->count())->toBe(0);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/previous'));
});

test('expired tokens refresh and transient provider failures preserve selected entries for retry', function () {
    $connection = googleTestConnection($this->user, ['calendar_id' => 'calendar.test', 'expires_at' => now()->subMinute()]);
    $entry = googleTestMeeting($this->user);
    $connection->items()->create(['source_type' => 'meeting', 'source_id' => $entry->id]);
    $failure = true;
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'renewed', 'expires_in' => 3600]),
        'www.googleapis.com/*' => function () use (&$failure) {
            return $failure ? Http::response(['error' => 'private-provider-details'], 503) : Http::response(['id' => 'event']);
        }]);
    expect($this->google->sync($connection))->toBeFalse()->and($connection->fresh()->sync_error)->not->toContain('private-provider-details')
        ->and($connection->items()->count())->toBe(1)->and($connection->fresh()->access_token)->toBe('renewed');
    Http::assertSent(fn ($r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r['grant_type'] === 'refresh_token');
    $failure = false;
    expect($this->google->sync($connection))->toBeTrue()->and($connection->fresh()->sync_error)->toBeNull();
});

test('google event payload respects all-day dates and Warsaw daylight saving time', function () {
    $task = Task::create(['title' => 'Zadanie', 'due_date' => '2026-03-29', 'assigned_to' => $this->user->id]);
    $payload = $this->google->payload($task);
    expect($payload['start'])->toBe(['date' => '2026-03-29'])->and($payload['end'])->toBe(['date' => '2026-03-30']);
    $link = route('board.open', ['kind' => 'task', 'id' => $task->id]);
    expect($payload['source']['url'])->toBe($link)->and($payload['description'])->toContain($link);
    $task->update(['scheduled_time' => '10:00']);
    expect($this->google->payload($task)['start']['dateTime'])->toBe('2026-03-29T10:00:00+02:00');
});

test('own crm tasks are selectable while unassigned foreign and inaccessible project tasks are rejected', function () {
    googleTestConnection($this->user);
    $task = Task::create(['title' => 'Moje zadanie', 'due_date' => '2026-12-10', 'assigned_to' => $this->user->id]);
    $foreign = Task::create(['title' => 'Cudze zadanie', 'due_date' => '2026-12-10', 'assigned_to' => User::factory()->create()->id]);
    $this->actingAs($this->user)->post(route('calendar.google.select'), ['source_type' => 'task', 'source_id' => $task->id, 'enabled' => 1])->assertRedirect();
    $this->post(route('calendar.google.select'), ['source_type' => 'task', 'source_id' => $foreign->id, 'enabled' => 1])->assertForbidden();
    $task->forceFill(['project_id' => 999]);
    expect($this->google->eligible($this->user, $task))->toBeFalse();
    Http::assertNothingSent();
});

test('a provider conflict updates the same event and deleted sources remove their mirror', function () {
    $connection = googleTestConnection($this->user, ['calendar_id' => 'calendar.test']);
    $entry = googleTestMeeting($this->user);
    $item = $connection->items()->create(['source_type' => 'meeting', 'source_id' => $entry->id]);
    Http::fake(function ($request) {
        return $request->method() === 'POST' ? Http::response([], 409) : Http::response([], 200);
    });
    expect($this->google->sync($connection))->toBeTrue();
    $id = $item->fresh()->event_id;
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['id'] === $id);
    Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/'.$id));
    $entry->delete();
    expect($this->google->sync($connection))->toBeTrue()->and($connection->items()->count())->toBe(0);
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/'.$id));
});

test('disconnect revokes only the current users grant and deletes encrypted local credentials', function () {
    $connection = googleTestConnection($this->user);
    $other = googleTestConnection(User::factory()->create());
    Http::fake(['oauth2.googleapis.com/revoke' => Http::response([], 200)]);
    $this->actingAs($this->user)->delete(route('calendar.google.disconnect'))->assertRedirect();
    expect($connection->fresh())->toBeNull()->and($other->fresh())->not->toBeNull();
    Http::assertSent(fn ($r) => $r['token'] === 'refresh.test');
});

test('calendar access and configuration are required and readonly users cannot connect', function () {
    $readonly = Permission::findOrCreate('system.full_read_only');
    $this->user->givePermissionTo($readonly);
    $this->actingAs($this->user)->post(route('calendar.google.connect'))->assertForbidden();
    $this->get(route('calendar.google.callback', ['state' => 'test', 'code' => 'test']))->assertForbidden();
    $this->user->revokePermissionTo($readonly);
    config(['services.google_calendar.client_secret' => null]);
    $this->post(route('calendar.google.connect'))->assertStatus(503);
    CompanySettings::create(['name' => 'Firma', 'enabled_modules' => ['crm']]);
    $this->get(route('calendar.google.index'))->assertForbidden();
    Http::assertNothingSent();
});

test('a task creator can opt in only the connected assignees calendar while leaving their own untouched', function () {
    Mail::fake();
    $creator = $this->user;
    $creator->givePermissionTo(Permission::findOrCreate('crm.tasks.team.manage'));
    $recipient = User::factory()->create(['is_active' => true]);
    $recipient->assignRole('google_calendar_employee');
    $recipientConnection = googleTestConnection($recipient);
    $creatorConnection = googleTestConnection($creator);
    $data = ['title' => 'Zadanie od przełożonego', 'assigned_to' => $recipient->id, 'status' => 'todo', 'priority' => 'medium', 'due_date' => '2026-12-20', 'google_calendar_sync' => 1];
    $this->actingAs($creator)->post(route('crm.tasks.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $task = Task::where('title', $data['title'])->sole();
    expect($recipientConnection->items()->sole()->source_id)->toBe($task->id)->and($creatorConnection->items()->count())->toBe(0);
    $this->put(route('crm.tasks.update', $task), array_replace($data, ['title' => 'Zmienione zadanie', 'google_calendar_sync' => 0]))->assertSessionHasNoErrors()->assertRedirect();
    expect($recipientConnection->items()->sole()->enabled)->toBeTrue();
    Http::assertNothingSent();
});

test('an assignee can synchronize a received task without edit rights or its creators opt in', function () {
    $this->user->syncRoles(Role::findOrCreate('google_calendar_reader'));
    $this->user->givePermissionTo([Permission::findOrCreate('calendar.view'), Permission::findOrCreate('crm.view')]);
    $creator = User::factory()->create();
    $connection = googleTestConnection($this->user);
    $task = Task::create(['title' => 'Otrzymane zadanie', 'created_by' => $creator->id, 'assigned_to' => $this->user->id, 'due_date' => '2026-12-20', 'status' => 'todo']);
    expect($this->user->can('update', $task))->toBeFalse();
    $this->actingAs($this->user)->get(route('board.mine'))->assertOk()->assertSee('data-google-calendar-toggle', false)->assertSee('Otrzymane zadanie');
    $this->postJson(route('calendar.google.select'), ['source_type' => 'task', 'source_id' => $task->id, 'enabled' => true])->assertOk()->assertJsonPath('enabled', true);
    expect($connection->items()->sole()->enabled)->toBeTrue();
    $other = Task::create(['title' => 'Cudze zadanie', 'assigned_to' => $creator->id, 'due_date' => '2026-12-20']);
    $this->postJson(route('calendar.google.select'), ['source_type' => 'task', 'source_id' => $other->id, 'enabled' => true])->assertForbidden();
    $this->postJson(route('calendar.google.select'), ['source_type' => 'task', 'source_id' => $task->id, 'enabled' => false])->assertOk()->assertJsonPath('enabled', false);
});

test('invalid auto synchronization does not partially create a task', function (bool $hasConnection) {
    Mail::fake();
    if ($hasConnection) {
        googleTestConnection($this->user);
    }
    $data = ['title' => 'Zadanie wymagające poprawy', 'assigned_to' => $this->user->id, 'status' => 'todo', 'priority' => 'medium', 'google_calendar_sync' => 1];
    if (! $hasConnection) {
        $data['due_date'] = '2026-12-20';
    }
    $this->actingAs($this->user)->post(route('crm.tasks.store'), $data)->assertSessionHasErrorsIn('taskCreate', 'google_calendar_sync');
    expect(Task::where('title', $data['title'])->count())->toBe(0);
    Http::assertNothingSent();
})->with([true, false]);

test('new calendar meetings can be automatically selected without exporting unrelated entries', function () {
    $connection = googleTestConnection($this->user);
    $data = ['title' => 'Spotkanie automatyczne', 'calendar_kind' => 'meeting', 'due_date' => '2026-12-20', 'scheduled_time' => '12:00', 'google_calendar_sync' => 1];
    $this->actingAs($this->user)->post(route('calendar.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    expect($connection->items()->sole()->source_id)->toBe(BoardTask::where('title', $data['title'])->sole()->id);
    $this->post(route('calendar.store'), array_replace($data, ['title' => 'Bez synchronizacji', 'google_calendar_sync' => 0]))->assertSessionHasNoErrors()->assertRedirect();
    expect($connection->items()->count())->toBe(1);
});

test('project and audit tasks support connected assignee opt in and own board synchronization', function (string $kind) {
    $actor = User::factory()->create();
    $actor->assignRole(Role::findOrCreate('superadmin'));
    $this->user->givePermissionTo(Permission::findOrCreate('system.full_access'));
    $company = Company::create(['name' => 'Firma']);
    $owner = $kind === 'project'
        ? Project::create(['name' => 'Projekt', 'number' => 'GOOGLE-1', 'company_id' => $company->id, 'manager_id' => $actor->id])
        : Audit::create(['title' => 'Audyt', 'number' => 'GOOGLE-2', 'company_id' => $company->id, 'manager_id' => $actor->id]);
    $owner->members()->attach($this->user);
    $connection = googleTestConnection($this->user);
    $data = ['title' => 'Etap Google', 'assigned_to' => $this->user->id, 'start_date' => '2026-12-10', 'due_date' => '2026-12-20', 'status' => 'todo', 'priority' => 'medium', 'progress' => 0, 'google_calendar_sync' => true];
    $prefix = $kind === 'project' ? 'projects' : 'audits';
    $this->actingAs($actor)->postJson(route($prefix.'.tasks.store', $owner), $data)->assertCreated();
    $task = $owner->tasks()->where('title', $data['title'])->sole();
    expect($connection->items()->sole()->source_id)->toBe($task->id);
    $stageCard = BoardTask::where('source_stage_id', $task->id)->first();
    if ($stageCard) {
        $this->actingAs($this->user)->postJson(route('calendar.google.select'), ['source_type' => 'meeting', 'source_id' => $stageCard->id, 'enabled' => true])->assertOk();
        expect($connection->items()->count())->toBe(1);
    }
    $boardData = ['title' => 'Zadanie Google', 'assigned_to' => $this->user->id, 'due_date' => '2026-12-20', 'status' => 'todo', 'google_calendar_sync' => true];
    $this->actingAs($actor)->postJson(route('board.store', [$kind, $owner->id]), $boardData)->assertCreated();
    $card = BoardTask::where('title', 'Zadanie Google')->sole();
    expect($connection->items()->where('source_type', 'meeting')->sole()->source_id)->toBe($card->id);
    $this->actingAs($this->user)->postJson(route('calendar.google.select'), ['source_type' => 'meeting', 'source_id' => $card->id, 'enabled' => true])->assertOk();
    $this->get(route('board.mine'))->assertOk()->assertSee('data-google-calendar-toggle', false);
    Http::assertNothingSent();
})->with(['project', 'audit']);

test('a google task link returns through login to the exact task and denies unrelated users', function () {
    $task = Task::create(['title' => 'Dokładnie to zadanie z Google', 'description' => 'Szczegóły zadania', 'assigned_to' => $this->user->id, 'due_date' => '2026-12-20', 'status' => 'todo']);
    $url = route('board.open', ['kind' => 'task', 'id' => $task->id]);
    $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
    $this->post(route('login'), ['email' => $this->user->email, 'password' => 'password'])->assertSessionHasNoErrors()->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee($task->title)->assertSee('Szczegóły zadania');
    $other = User::factory()->create(['is_active' => true]);
    $other->assignRole('google_calendar_employee');
    $this->actingAs($other)->get($url)->assertNotFound();
    $this->actingAs($this->user);
    $task->delete();
    $this->get($url)->assertNotFound();
});

test('meeting links open only visible entries and payloads contain the exact meeting URL', function () {
    $entry = googleTestMeeting($this->user);
    $url = route('board.open', ['kind' => 'meeting', 'id' => $entry->id]);
    expect($this->google->payload($entry)['source']['url'])->toBe($url);
    $this->actingAs($this->user)->get($url)->assertOk()->assertSee($entry->title);
    $other = User::factory()->create(['is_active' => true]);
    $other->assignRole('google_calendar_employee');
    $this->actingAs($other)->get($url)->assertNotFound();
});

test('project and audit links preserve owner access checks', function (string $kind) {
    $company = Company::create(['name' => 'Firma linków']);
    $this->user->givePermissionTo(Permission::findOrCreate($kind === 'project' ? 'projects.view' : 'audits.view'));
    if ($kind === 'project') {
        $this->user->givePermissionTo(Permission::findOrCreate('projects.schedule.view'));
    }
    $owner = $kind === 'project'
        ? Project::create(['name' => 'Projekt linków', 'number' => 'LINK-1', 'company_id' => $company->id, 'manager_id' => $this->user->id])
        : Audit::create(['title' => 'Audyt linków', 'number' => 'LINK-2', 'company_id' => $company->id, 'manager_id' => $this->user->id]);
    $task = $owner->tasks()->create(['title' => 'Etap z linkiem', 'assigned_to' => $this->user->id, 'due_date' => '2026-12-20']);
    $this->actingAs($this->user)->get(route('board.open', ['kind' => 'task', 'id' => $task->id]))->assertOk()->assertSee('Etap z linkiem');
    $this->user->revokePermissionTo($kind === 'project' ? 'projects.view' : 'audits.view');
    $this->get(route('board.open', ['kind' => 'task', 'id' => $task->id]))->assertForbidden();
})->with(['project', 'audit']);
