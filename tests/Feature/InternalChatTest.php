<?php

use App\Mail\InternalChatNotification;
use App\Models\ActivityLog;
use App\Models\Audit;
use App\Models\BoardTask;
use App\Models\Company;
use App\Models\InternalMessage;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->sender = User::factory()->create();
    $this->sender->assignRole(Role::findOrCreate('superadmin'));
    $this->recipient = User::factory()->create();
    $this->stranger = User::factory()->create();
    foreach ([$this->recipient, $this->stranger] as $user) {
        $user->assignRole(Role::findOrCreate('chat_worker'));
        foreach (['projects.view', 'projects.schedule.view', 'audits.view', 'crm.view', 'crm.tasks.own.manage'] as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name));
        }
    }
    $this->company = Company::create(['name' => 'Czat testowy', 'company_type' => 'client', 'status' => 'active']);
    $this->project = Project::create(['number' => 'CHAT/P', 'name' => 'Projekt czatu', 'company_id' => $this->company->id, 'manager_id' => $this->sender->id, 'status' => 'active']);
    $this->audit = Audit::create(['number' => 'CHAT/A', 'title' => 'Audyt czatu', 'company_id' => $this->company->id, 'manager_id' => $this->sender->id, 'status' => 'draft']);
    $this->project->members()->attach($this->recipient);
    $this->audit->members()->attach($this->recipient);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.test', 'mail.from.address' => 'app@chat.test']);
    Mail::fake();
    $this->actingAs($this->sender);
});

function chatThread($test, array $extra = []): int
{
    return $test->postJson(route('internal-chat.start'), $extra + ['kind' => 'direct', 'recipient_id' => $test->recipient->id])->assertOk()->json('id');
}

function chatSend($test, int $id, array $extra = [])
{
    return $test->postJson(route('internal-chat.send', $id), $extra + ['body' => 'Treść pytania <script>alert(1)</script>', 'client_id' => (string) Str::uuid()]);
}

test('direct chats are private deduplicated and never mark GET as read', function () {
    $id = chatThread($this);
    expect(chatThread($this))->toBe($id);
    $message = chatSend($this, $id)->assertOk()->assertJsonPath('message.mail_status', 'off')->json('message.id');
    Mail::assertNothingSent();
    expect(ActivityLog::where('auditable_type', InternalMessage::class)->count())->toBe(0);
    $this->actingAs($this->recipient);
    $this->getJson(route('internal-chat.index'))->assertJsonPath('total_unread', 1);
    $this->getJson(route('internal-chat.show', $id))->assertOk()->assertJsonPath('messages.0.read_at', null);
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $message])->assertOk();
    $read = InternalMessage::find($message)->read_at;
    expect($read)->not->toBeNull();
    $this->travel(2)->minutes();
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $message])->assertOk();
    expect(InternalMessage::find($message)->read_at->equalTo($read))->toBeTrue();
    $this->getJson(route('internal-chat.index'))->assertJsonPath('total_unread', 0);
    $this->actingAs($this->stranger);
    $this->getJson(route('internal-chat.index'))->assertJsonCount(0, 'conversations');
    $this->getJson(route('internal-chat.show', $id))->assertNotFound();
    chatSend($this, $id)->assertNotFound();
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $message])->assertNotFound();
});

test('task conversations preserve project audit and CRM context and default mail', function (string $kind) {
    $task = $kind === 'crm'
        ? Task::create(['title' => 'Zadanie CRM', 'status' => 'todo', 'priority' => 'medium', 'company_id' => $this->company->id, 'created_by' => $this->sender->id, 'assigned_to' => $this->recipient->id])
        : BoardTask::create([$kind.'_id' => $this->$kind->id, 'title' => 'Zadanie projektu lub audytu', 'created_by' => $this->sender->id, 'assigned_to' => $this->recipient->id]);
    $type = $kind === 'crm' ? 'crm' : 'board';
    $this->actingAs($this->recipient);
    $id = $this->postJson(route('internal-chat.start'), ['kind' => $type, 'task_id' => $task->id])->assertOk()->json('id');
    $this->getJson(route('internal-chat.show', $id))->assertJsonPath('context.title', $task->title);
    chatSend($this, $id)->assertOk()->assertJsonPath('message.mail_status', 'sent');
    Mail::assertSent(InternalChatNotification::class, fn ($mail) => $mail->hasTo($this->sender->email) && $mail->conversationId === $id && $mail->taskQuestion);
    chatSend($this, $id, ['notify_mail' => false])->assertOk()->assertJsonPath('message.mail_status', 'off');
    Mail::assertSentCount(1);
    $this->get(route('board.mine'))->assertOk()->assertSee('data-task-chat', false)->assertSee('id="internal-chat"', false)->assertDontSee('aria-label="Otwórz kalendarz"', false);
})->with(['project', 'audit', 'crm']);

test('revoked task access hides history and blocks both new questions and sends', function () {
    $task = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Poufne zadanie', 'created_by' => $this->sender->id]);
    $id = chatThread($this, ['kind' => 'board', 'task_id' => $task->id]);
    chatSend($this, $id, ['notify_mail' => false])->assertOk();
    $this->project->members()->detach($this->recipient);
    chatSend($this, $id)->assertForbidden();
    $this->actingAs($this->recipient);
    $this->getJson(route('internal-chat.index'))->assertJsonPath('total_unread', 0)->assertJsonCount(0, 'conversations');
    $this->getJson(route('internal-chat.show', $id))->assertNotFound();
    $this->postJson(route('internal-chat.start'), ['kind' => 'board', 'task_id' => $task->id])->assertNotFound();
    $this->actingAs($this->sender);
    $this->postJson(route('internal-chat.start'), ['kind' => 'board', 'task_id' => $task->id, 'recipient_id' => $this->stranger->id])->assertUnprocessable();
});

test('mail choice is idempotent and failures preserve messages without claiming sent', function () {
    $id = chatThread($this);
    $payload = ['client_id' => (string) Str::uuid(), 'notify_mail' => true];
    chatSend($this, $id, $payload)->assertOk()->assertJsonPath('message.mail_status', 'sent');
    chatSend($this, $id, $payload)->assertOk();
    expect(InternalMessage::count())->toBe(1);
    Mail::assertSentCount(1);
    config(['mail.default' => 'log']);
    chatSend($this, $id, ['notify_mail' => true])->assertOk()->assertJsonPath('message.mail_status', 'failed');
    expect(InternalMessage::count())->toBe(2);
    Mail::assertSentCount(1);
});

test('clients inactive accounts self messages invalid contexts and spoofed read ids are rejected', function () {
    $id = chatThread($this);
    $own = chatSend($this, $id)->assertOk()->json('message.id');
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $own])->assertOk();
    expect(InternalMessage::find($own)->read_at)->toBeNull();
    $otherThread = chatThread($this, ['recipient_id' => $this->stranger->id]);
    $foreign = chatSend($this, $otherThread)->assertOk()->json('message.id');
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $foreign])->assertUnprocessable();
    $this->postJson(route('internal-chat.start'), ['kind' => 'direct', 'recipient_id' => $this->sender->id])->assertUnprocessable();
    $this->postJson(route('internal-chat.start'), ['kind' => 'App\\Models\\User', 'task_id' => 1])->assertUnprocessable();
    $this->recipient->update(['is_active' => false]);
    chatSend($this, $id)->assertUnprocessable();
    $client = User::factory()->create();
    $client->assignRole(Role::findOrCreate('client_user'));
    $this->getJson(route('internal-chat.users'))->assertOk()->assertDontSee($client->name)->assertDontSee($this->recipient->name);
    $this->actingAs($client);
    $this->getJson(route('internal-chat.index'))->assertForbidden();
    $this->getJson(route('internal-chat.show', $id))->assertForbidden();
    chatSend($this, $id)->assertForbidden();
});

test('message pagination retains complete history and receipts only acknowledge the supplied prefix', function () {
    $id = chatThread($this);
    foreach (range(1, 55) as $n) {
        InternalMessage::create(['conversation_id' => $id, 'sender_id' => $this->sender->id, 'body' => 'Wiadomość '.$n, 'client_id' => (string) Str::uuid()]);
    }
    $this->actingAs($this->recipient);
    $data = $this->getJson(route('internal-chat.show', $id))->assertOk()->assertJsonPath('has_more', true)->assertJsonCount(50, 'messages')->json();
    $this->getJson(route('internal-chat.show', ['id' => $id, 'before' => $data['messages'][0]['id']]))->assertJsonCount(5, 'messages')->assertJsonPath('has_more', false);
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $data['messages'][0]['id']])->assertOk();
    expect(InternalMessage::whereNotNull('read_at')->count())->toBe(6);
});

test('task recipient picker excludes people without project access', function () {
    $task = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Wybór rozmówcy']);
    $this->getJson(route('internal-chat.users', ['kind' => 'board', 'task_id' => $task->id]))
        ->assertOk()->assertJsonCount(1, 'users')->assertJsonPath('users.0.id', $this->recipient->id);
});

test('archiving a task preserves its conversation and permanent removal hides it', function () {
    $task = BoardTask::create(['project_id' => $this->project->id, 'title' => 'Archiwalne zadanie', 'created_by' => $this->sender->id, 'assigned_to' => $this->recipient->id]);
    $id = chatThread($this, ['kind' => 'board', 'task_id' => $task->id]);
    $task->delete();
    $this->actingAs($this->recipient);
    $this->getJson(route('internal-chat.show', $id))->assertOk()->assertJsonPath('context.title', 'Archiwalne zadanie');
    $task->forceDelete();
    $this->getJson(route('internal-chat.show', $id))->assertNotFound();
});

test('read only accounts cannot send or confirm reading and inactive accounts cannot list conversations', function () {
    $id = chatThread($this);
    $message = chatSend($this, $id)->assertOk()->json('message.id');
    $this->recipient->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
    $this->actingAs($this->recipient);
    $this->getJson(route('internal-chat.show', $id))->assertOk();
    chatSend($this, $id)->assertForbidden();
    $this->postJson(route('internal-chat.read', $id), ['through_id' => $message])->assertForbidden();
    expect(InternalMessage::find($message)->read_at)->toBeNull();
    $this->recipient->update(['is_active' => false]);
    $this->getJson(route('internal-chat.index'))->assertUnauthorized();
});

test('notification contains an authenticated conversation link without disclosing the chat body', function () {
    $mail = new InternalChatNotification('Anna Nowak', 42, true);
    $html = $mail->render();
    expect($html)->toContain(route('board.mine', ['chat' => 42]))->toContain('Anna Nowak')->not->toContain('Treść pytania');
});
