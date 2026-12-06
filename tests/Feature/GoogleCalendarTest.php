<?php

use App\Models\BoardTask;
use App\Models\CompanySettings;
use App\Models\GoogleCalendarConnection;
use App\Models\Task;
use App\Models\User;
use App\Services\GoogleCalendarService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
