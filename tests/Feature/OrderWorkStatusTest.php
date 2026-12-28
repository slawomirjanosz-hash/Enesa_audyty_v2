<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Services\DefaultTemplates;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Jobs\SyncOrderMailbox;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderInbox;
use App\Modules\Orders\Services\OrderMailSync;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function mailWorkFixture(): array
{
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin'));
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Umowa sprzedaży', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $box = OrderMailbox::create(['email' => 'office-'.Str::uuid().'@example.invalid', 'imap_host' => 'imap.invalid', 'smtp_host' => 'smtp.invalid',
        'username' => 'test', 'password' => 'TEST_PASSWORD', 'enabled' => true, 'import_from' => today()->subDays(2)]);
    $box->senderRules()->create(['sender_email' => 'client@example.invalid', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $source = $order->messages()->create(['mailbox_id' => $box->id, 'source_key' => 'original', 'message_id' => 'original@example.invalid',
        'sender' => 'client@example.invalid', 'recipient' => $box->email, 'subject' => 'Umowa', 'body' => 'Proszę o umowę',
        'direction' => 'incoming', 'received_at' => now(), 'analysis_status' => 'done']);

    return [$owner, $order, $box, $source];
}

beforeEach(function () {
    CompanySettings::create(['name' => 'Kancelaria testowa', 'enabled_modules' => ['orders']]);
    config(['orders.real_mail' => true]);
    Cache::flush();
    Queue::fake();
});

test('receive is visible in correspondence queues only its mailbox once and preserves dates and sender rules', function () {
    [$owner, $order, $box, $source] = mailWorkFixture();
    [$otherOwner, $other, $otherBox] = mailWorkFixture();
    $date = $box->import_from->format('Y-m-d');
    $this->actingAs($owner)->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk()->assertSee('Odbierz pocztę');
    $this->postJson(route('orders.case.mail.receive', $order))->assertAccepted();
    $this->postJson(route('orders.case.mail.receive', $order))->assertAccepted();
    Queue::assertPushed(SyncOrderMailbox::class, 1);
    Queue::assertPushed(SyncOrderMailbox::class, fn ($job) => $job->mailboxId === $box->id && ! $job->once);
    expect($box->fresh()->import_from->format('Y-m-d'))->toBe($date)->and($box->fresh()->senderRules()->count())->toBe(1);
    expect(app(OrderMailSync::class)->state($otherBox->id)['status'])->toBe('idle');
    $this->getJson(route('orders.case.work.status', $order))->assertOk()->assertJsonPath('receive.busy', true)->assertDontSee('TEST_PASSWORD');
    $order->caseDraft()->create(['status' => 'running', 'source_message_id' => $source->id, 'request_token' => (string) Str::uuid(), 'requested_by' => $owner->id]);
    if ($preview = getenv('MAIL_WORK_PREVIEW')) {
        if (! is_dir($preview)) {
            mkdir($preview, 0700, true);
        }
        file_put_contents($preview.'/work.html', $this->get(route('orders.show', [$order, 'tab' => 'messages']))->getContent());
        file_put_contents($preview.'/mail.html', $this->get(route('orders.area', 'mail'))->getContent());
    }
});

test('manual receipt reports running then complete and ingests only matching new mail without sending anything', function () {
    [$owner, $order, $box] = mailWorkFixture();
    app(OrderMailSync::class)->request($box);
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldReceive('receive')->once()->withArgs(function ($mailbox) use ($box) {
        expect(app(OrderMailSync::class)->state($box->id)['status'])->toBe('running');

        return $mailbox->id === $box->id;
    })->andReturn([
        ['source_key' => 'new', 'message_id' => 'new@example.invalid', 'references' => '<original@example.invalid>', 'sender' => 'client@example.invalid', 'subject' => 'Dane', 'body' => 'Nowa odpowiedź', 'received_at' => now()],
        ['source_key' => 'old', 'sender' => 'client@example.invalid', 'subject' => 'Archiwum', 'body' => 'Stare', 'received_at' => now()->subYear()],
        ['source_key' => 'unwanted', 'sender' => 'unwanted@example.invalid', 'subject' => 'Inny nadawca', 'body' => 'Inna treść', 'received_at' => now()],
    ]);
    $this->app->instance(MailProvider::class, $provider);
    (new SyncOrderMailbox($box->id))->handle(new OrderInbox);
    expect(app(OrderMailSync::class)->state($box->id)['status'])->toBe('ready');
    expect($order->messages()->where('source_key', 'new')->count())->toBe(1)->and($order->messages()->count())->toBe(2);
    Queue::assertPushed(AnalyzeOrderMessage::class, 1);
    $this->actingAs($owner)->getJson(route('orders.messages.updates', [$order, 'after' => 1]))->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Nowa odpowiedź'));
    $this->getJson(route('orders.case.work.status', $order))->assertJsonPath('receive.busy', false)->assertJsonPath('receive.status', 'ready');
    expect($order->messages()->where('direction', 'outgoing')->count())->toBe(0);
});

test('receive failures timeouts and stale jobs never claim that checking succeeded', function () {
    [$owner, $order, $box] = mailWorkFixture();
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldReceive('receive')->once()->andThrow(new RuntimeException('PRIVATE_CONNECTION_DETAILS'));
    $this->app->instance(MailProvider::class, $provider);
    (new SyncOrderMailbox($box->id))->handle(new OrderInbox);
    $this->actingAs($owner)->getJson(route('orders.case.work.status', $order))->assertOk()->assertJsonPath('receive.status', 'failed')->assertDontSee('PRIVATE_CONNECTION_DETAILS');
    app(OrderMailSync::class)->request($box);
    (new SyncOrderMailbox($box->id))->failed(new RuntimeException('PRIVATE_TIMEOUT'));
    expect(app(OrderMailSync::class)->state($box->id)['status'])->toBe('failed');
    app(OrderMailSync::class)->mark($box->id, 'running');
    $this->travel(11)->minutes();
    $this->getJson(route('orders.case.work.status', $order))->assertJsonPath('receive.status', 'unknown')->assertJsonPath('receive.busy', false);
});

test('a queued receive failure is released with bounded backoff without exposing provider details', function (int $attempt, int $delay) {
    [$owner, $order, $box] = mailWorkFixture();
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldReceive('receive')->once()->andThrow(new RuntimeException('PRIVATE_CONNECTION_DETAILS'));
    $this->app->instance(MailProvider::class, $provider);
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('getConnectionName')->andReturn('database');
    $job->shouldReceive('attempts')->andReturn($attempt);
    $job->shouldReceive('release')->once()->with($delay);
    $sync = new SyncOrderMailbox($box->id);
    $sync->setJob($job);
    $sync->handle(new OrderInbox);
    expect(app(OrderMailSync::class)->state($box->id)['status'])->toBe('queued');
    $this->actingAs($owner)->getJson(route('orders.case.work.status', $order))->assertOk()->assertJsonPath('receive.status', 'running')->assertJsonPath('receive.busy', true)->assertDontSee('PRIVATE_CONNECTION_DETAILS');
})->with([[1, 60], [2, 180]]);

test('manual receipt cannot expand case access or bypass mailbox and installation settings', function () {
    [$owner, $order, $box] = mailWorkFixture();
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole(Role::findOrCreate('lawyer'));
    $viewer->givePermissionTo(Permission::findOrCreate('orders.view'));
    $order->members()->attach($viewer);
    $this->actingAs($viewer)->get(route('orders.show', $order))->assertOk()->assertSee('Ręczny odbiór wymaga uprawnienia');
    $this->postJson(route('orders.case.mail.receive', $order))->assertForbidden();
    $this->postJson(route('orders.mail.receive'))->assertForbidden();
    $order->members()->detach($viewer);
    $viewer->givePermissionTo(Permission::findOrCreate('orders.settings'));
    $this->postJson(route('orders.case.mail.receive', $order))->assertNotFound();
    $this->getJson(route('orders.case.work.status', $order))->assertNotFound();
    $this->actingAs($owner);
    $box->update(['enabled' => false]);
    $this->postJson(route('orders.case.mail.receive', $order))->assertUnprocessable();
    $box->update(['enabled' => true]);
    config(['orders.real_mail' => false]);
    $this->postJson(route('orders.case.mail.receive', $order))->assertUnprocessable();
    Queue::assertNotPushed(SyncOrderMailbox::class);
});

test('work indicator follows analysis AI queue and document conversion and clears only after completion', function () {
    [$owner, $order, $box, $source] = mailWorkFixture();
    $this->actingAs($owner);
    $source->update(['analysis_status' => 'pending']);
    $status = fn () => $this->getJson(route('orders.case.work.status', $order))->assertOk();
    $status()->assertJsonPath('activity_html', fn ($html) => str_contains($html, 'AI analizuje korespondencję'));
    $source->update(['analysis_status' => 'done']);
    $draft = $order->caseDraft()->create(['status' => 'queued', 'source_message_id' => $source->id, 'request_token' => (string) Str::uuid(), 'requested_by' => $owner->id]);
    $status()->assertJsonPath('activity_html', fn ($html) => str_contains($html, 'czeka na rozpoczęcie'));
    $draft->update(['status' => 'running']);
    $status()->assertJsonPath('activity_html', fn ($html) => str_contains($html, 'AI przygotowuje treść dokumentu'));
    Storage::fake('local');
    config(['document-engine.disk' => 'local']);
    app(DefaultTemplates::class)->install();
    $engine = app(DocumentEngine::class);
    $document = $engine->create('legal-order', $order->id, 'Umowa', $owner->id);
    $version = $engine->revise($document, DocumentTemplate::firstOrFail()->versions()->firstOrFail(), ['title' => 'Umowa'], $owner->id, [], false);
    $draft->update(['status' => 'ready']);
    $status()->assertJsonPath('activity_html', fn ($html) => str_contains($html, 'pliki Word i PDF czekają'));
    $version->update(['status' => 'rendering']);
    $status()->assertJsonPath('activity_html', fn ($html) => str_contains($html, 'Tworzenie plików Word i PDF'));
    $this->get(route('document-engine.show', $document))->assertOk()->assertSee('order-work-spinner')->assertSee('aria-busy="true"', false);
    $version->update(['status' => 'ready']);
    $status()->assertDontSee('System pracuje');
    [$otherOwner, $other, $otherBox, $otherSource] = mailWorkFixture();
    $otherSource->update(['analysis_status' => 'pending']);
    $viewer = User::factory()->create(['is_active' => true]);
    $viewer->assignRole(Role::findOrCreate('lawyer'));
    $viewer->givePermissionTo(Permission::findOrCreate('orders.view'));
    $order->members()->attach($viewer);
    $this->actingAs($viewer)->getJson(route('orders.work.status'))->assertOk()->assertDontSee('AI analizuje');
});
