<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Jobs\SendOrderReply;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\OrderReplyComposer;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function replyComposerFixture(): array
{
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient przykładowy', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Przygotowanie umowy sprzedaży', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $mailbox = OrderMailbox::create(['email' => 'kancelaria@example.invalid', 'imap_host' => 'imap.invalid', 'imap_port' => 993, 'smtp_host' => 'smtp.invalid', 'smtp_port' => 587, 'username' => 'login', 'password' => 'test-only', 'enabled' => true]);
    $source = $order->messages()->create(['source_key' => 'source', 'message_id' => 'request@example.invalid', 'mailbox_id' => $mailbox->id,
        'sender' => 'klient@example.invalid', 'recipient' => $mailbox->email, 'subject' => 'Umowa sprzedaży', 'body' => 'Proszę o przygotowanie umowy.',
        'direction' => 'incoming', 'received_at' => now(), 'analysis_status' => 'done',
        'analysis_plan' => ['email_subject' => 'Dane do umowy', 'email_body' => "Dzień dobry,\nprosimy o podanie ceny sprzedaży."]]);

    return [$owner, $order, $source, $mailbox];
}

function replyComposerPost(array $draft): array
{
    return ['send_token' => (string) Str::uuid(), 'reply_source_id' => $draft['source']->id, 'reply_draft_revision' => $draft['revision'],
        'subject' => $draft['subject'], 'body' => $draft['body']];
}

beforeEach(function () {
    CompanySettings::create(['name' => 'Kancelaria testowa', 'short_name' => 'KMR', 'enabled_modules' => ['orders']]);
    config(['orders.real_mail' => true]);
    Queue::fake();
});

test('ready AI reply is editable and sendable in correspondence while document preparation continues', function () {
    [$owner, $order, $source] = replyComposerFixture();
    $order->caseDraft()->create(['source_message_id' => $source->id, 'status' => 'running', 'request_token' => (string) Str::uuid(), 'requested_by' => $owner->id]);
    $this->actingAs($owner);
    $page = $this->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-case-tab="messages"]//*[@id="reply-draft"]//textarea[@name="body" and not(@readonly)]')->length)->toBe(1);
    expect($xpath->query('//*[@id="reply-draft"]//button[not(@disabled)]')->length)->toBe(1);
    expect($xpath->query('//*[@id="assistant"]//textarea[@name="body"]')->length)->toBe(0);
    expect($xpath->query('//*[@id="assistant"]//*[@data-open-reply]')->length)->toBe(1);
    $this->getJson(route('orders.assistant.status', $order))->assertOk()->assertJsonPath('status', 'pending')->assertJson(fn ($json) => $json->where('reply_html', fn ($html) => str_contains($html, 'Wyślij odpowiedź do klienta'))->etc());
    $this->getJson(route('orders.messages.updates', [$order, 'after' => $source->id]))->assertOk()->assertJsonStructure(['reply_html']);
    Queue::assertNotPushed(SendOrderReply::class);
    if ($preview = getenv('LEGAL_REPLY_PREVIEW')) {
        if (! is_dir($preview)) {
            mkdir($preview, 0700, true);
        }
        file_put_contents($preview.'/reply.html', $page->getContent());
    }
});

test('edited AI reply queues once across refreshed forms targets the source sender and appears in the chat', function () {
    [$owner, $order, $source] = replyComposerFixture();
    $order->caseDraft()->create(['source_message_id' => $source->id, 'status' => 'running', 'request_token' => (string) Str::uuid(), 'requested_by' => $owner->id]);
    $draft = app(OrderReplyComposer::class)->forOrder($order);
    $post = replyComposerPost($draft);
    $post['body'] = 'Dzień dobry, proszę o podanie uzgodnionej ceny.';
    $this->actingAs($owner)->post(route('orders.messages.reply', [$order, $source]), $post)->assertSessionHasNoErrors();
    $post['send_token'] = (string) Str::uuid();
    $this->post(route('orders.messages.reply', [$order, $source]), $post)->assertSessionHasNoErrors();
    $outgoing = $order->messages()->where('direction', 'outgoing')->firstOrFail();
    expect($outgoing->recipient)->toBe($source->sender)->and($outgoing->body)->toBe($post['body'])->and($outgoing->status)->toBe('queued');
    expect($order->messages()->where('direction', 'outgoing')->count())->toBe(1);
    Queue::assertPushed(SendOrderReply::class, 1);
    expect(app(OrderReplyComposer::class)->forOrder($order->fresh()))->toBeNull();
    $this->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk()->assertSee($post['body'])->assertSee('Oczekuje na wysyłkę')->assertDontSee('Gotowa prośba do klienta o uzupełnienie danych');
});

test('new client reply or changed AI text prevents sending a stale prepared reply', function () {
    [$owner, $order, $source] = replyComposerFixture();
    $post = replyComposerPost(app(OrderReplyComposer::class)->forOrder($order));
    $source->update(['analysis_plan' => ['email_subject' => 'Nowe ustalenia', 'email_body' => 'Prosimy o aktualną cenę.']]);
    $this->actingAs($owner)->post(route('orders.messages.reply', [$order, $source]), $post)->assertSessionHasErrors('body');
    $post = replyComposerPost(app(OrderReplyComposer::class)->forOrder($order->fresh()));
    $order->messages()->create(['source_key' => 'new-answer', 'sender' => 'klient@example.invalid', 'recipient' => 'kancelaria@example.invalid', 'subject' => 'Dane kompletne', 'body' => 'Cena została uzupełniona.', 'received_at' => now()->addMinute(), 'direction' => 'incoming', 'analysis_status' => 'done']);
    $this->post(route('orders.messages.reply', [$order, $source]), $post)->assertSessionHasErrors('body');
    expect($order->messages()->where('direction', 'outgoing')->count())->toBe(0);
    Queue::assertNotPushed(SendOrderReply::class);
});

test('completed review clears obsolete questions and sent or uncertain replies are not proposed again', function () {
    [$owner, $order, $source] = replyComposerFixture();
    $order->caseDraft()->create(['source_message_id' => $source->id, 'status' => 'ready', 'request_token' => (string) Str::uuid(), 'requested_by' => $owner->id, 'email_body' => null]);
    expect(app(OrderReplyComposer::class)->forOrder($order->fresh()))->toBeNull();
    $order->caseDraft()->update(['status' => 'running']);
    $draft = app(OrderReplyComposer::class)->forOrder($order->fresh());
    expect($draft)->not->toBeNull();
    $order->messages()->create(['source_key' => app(OrderReplyComposer::class)->sourceKey($source, $draft['revision']), 'sender' => 'kancelaria@example.invalid', 'recipient' => $source->sender,
        'mailbox_id' => $source->mailbox_id, 'subject' => 'Dane', 'body' => 'Wysłana odpowiedź', 'direction' => 'outgoing', 'status' => 'failed']);
    expect(app(OrderReplyComposer::class)->forOrder($order->fresh()))->toBeNull();
});

test('prepared reply respects case permissions mailbox state and source association', function () {
    [$owner, $order, $source, $mailbox] = replyComposerFixture();
    $draft = app(OrderReplyComposer::class)->forOrder($order);
    $post = replyComposerPost($draft);
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole(Role::findOrCreate('lawyer', 'web'));
    $viewer->givePermissionTo(Permission::findOrCreate('orders.view', 'web'));
    $order->members()->attach($viewer);
    $this->actingAs($viewer)->get(route('orders.show', $order))->assertOk()->assertSee('Wysłanie odpowiedzi wymaga prowadzącego');
    $this->post(route('orders.messages.reply', [$order, $source]), $post)->assertForbidden();
    $mailbox->update(['enabled' => false]);
    $this->actingAs($owner)->post(route('orders.messages.reply', [$order, $source]), $post)->assertSessionHasErrors('body');
    $mailbox->update(['enabled' => true]);
    $another = LegalOrder::create(['title' => 'Inna sprawa', 'company_id' => $order->company_id, 'owner_id' => $owner->id]);
    $this->post(route('orders.messages.reply', [$another, $source]), $post)->assertNotFound();
    $order->update(['status' => 'completed']);
    $this->post(route('orders.messages.reply', [$order, $source]), $post)->assertUnprocessable();
    Queue::assertNotPushed(SendOrderReply::class);
});

test('an older mail imported later cannot replace the current reply recipient', function () {
    [$owner, $order, $source] = replyComposerFixture();
    $order->messages()->create(['source_key' => 'old-import', 'sender' => 'inny@example.invalid', 'recipient' => 'kancelaria@example.invalid', 'subject' => 'Archiwum', 'body' => 'Stara treść',
        'direction' => 'incoming', 'received_at' => now()->subMonth(), 'analysis_status' => 'done', 'analysis_plan' => ['email_body' => 'Nieaktualne pytanie']]);
    expect(app(OrderReplyComposer::class)->forOrder($order->fresh())['source']->id)->toBe($source->id);
    $this->actingAs($owner)->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk()->assertSee('prosimy o podanie ceny sprzedaży.');
});
