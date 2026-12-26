<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Jobs\SyncOrderMailbox;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\MailProvider;
use App\Modules\Orders\Services\OrderInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function mailSettingsAdmin(): User
{
    return User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('superadmin'));
}

function mailSettingsData(string $email = 'biuro@example.invalid'): array
{
    return ['email' => $email, 'imap_host' => 'imap.example.invalid', 'imap_port' => 993, 'imap_encryption' => 'ssl',
        'smtp_host' => 'smtp.example.invalid', 'smtp_port' => 587, 'smtp_encryption' => 'tls',
        'username' => 'private-login', 'password' => 'private-password', 'enabled' => true];
}

function mailSettingsBox(string $email = 'biuro@example.invalid'): OrderMailbox
{
    return OrderMailbox::create(mailSettingsData($email) + ['sender_filter_enabled' => true, 'import_from' => '2020-01-01']);
}

function mailSettingsClient(string $name = 'Klient testowy'): Company
{
    return Company::create(['name' => $name, 'company_type' => 'client', 'status' => 'active', 'is_owner' => false]);
}

beforeEach(function () {
    config(['orders.real_mail' => false, 'orders.profile' => 'general']);
    CompanySettings::create(['name' => 'Kancelaria', 'enabled_modules' => ['dashboard', 'orders']]);
});

test('adding a different mailbox creates a separate account while duplicate creation never overwrites one', function () {
    $this->actingAs(mailSettingsAdmin());
    $first = mailSettingsBox();
    $this->get(route('orders.settings.mailbox.create'))->assertOk()->assertSee('Dodaj skrzynkę pocztową');
    $this->post(route('orders.settings.mailbox'), mailSettingsData('serwis@example.invalid'))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('legal_mailboxes', 2);
    $this->post(route('orders.settings.mailbox'), array_replace(mailSettingsData(), ['imap_host' => 'wrong.invalid']))->assertSessionHasErrors('email');
    expect($first->fresh()->imap_host)->toBe('imap.example.invalid');
    $this->assertDatabaseCount('legal_mailboxes', 2);
});

test('mailbox editing prefills connection settings preserves blank credentials and never creates another account', function () {
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $client = mailSettingsClient();
    $rule = $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $this->actingAs($admin)->get(route('orders.settings.mailbox.edit', $box))->assertOk()
        ->assertSee('value="imap.example.invalid"', false)->assertSee('value="993"', false)
        ->assertSee('value="smtp.example.invalid"', false)->assertDontSee('private-login')->assertDontSee('private-password');
    $data = array_replace(mailSettingsData(), ['username' => '', 'password' => '', 'imap_port' => 143, 'imap_encryption' => 'tls']);
    $this->put(route('orders.settings.mailbox.update', $box), $data)->assertRedirect(route('orders.settings', ['mailbox' => $box->id]));
    expect($box->fresh()->imap_port)->toBe(143)->and($box->fresh()->password)->toBe('private-password')
        ->and($box->fresh()->username)->toBe('private-login')->and($rule->fresh()->mailbox_id)->toBe($box->id);
    $this->assertDatabaseCount('legal_mailboxes', 1);
    $data['password'] = 'new-private-password';
    $this->put(route('orders.settings.mailbox.update', $box), $data)->assertSessionHasNoErrors();
    expect($box->fresh()->password)->toBe('new-private-password')
        ->and(DB::table('legal_mailboxes')->where('id', $box->id)->value('password'))->not->toBe('new-private-password');
});

test('one mailbox supports five independent client rules and another mailbox keeps its own rules', function () {
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $other = mailSettingsBox('inna@example.invalid');
    $this->actingAs($admin);
    for ($i = 1; $i <= 5; $i++) {
        $client = mailSettingsClient('Klient numer '.$i);
        $this->post(route('orders.settings.rule', $box), ['sender_email' => 'klient'.$i.'@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'hourly_rate' => '150,00', 'enabled' => 1])->assertSessionHasNoErrors();
    }
    expect($box->senderRules()->count())->toBe(5)->and($other->senderRules()->count())->toBe(0);
    $this->get(route('orders.settings', ['mailbox' => $box->id]))->assertOk()->assertSee('Edytuj połączenie')->assertSee('Reguły tej skrzynki');
    $page = $this->get(route('orders.rules.index', ['mailbox_id' => $box->id]))->assertOk()->assertSee('Reguły poczty')->assertSee('data-sort-value="15000"', false);
    for ($i = 1; $i <= 5; $i++) {
        $page->assertSee('Klient numer '.$i)->assertSee('klient'.$i.'@example.invalid');
    }
    $first = $box->senderRules()->first();
    $this->post(route('orders.settings.rule', $box), ['sender_email' => strtoupper($first->sender_email), 'company_id' => $first->company_id, 'owner_id' => $admin->id])->assertSessionHasErrors('sender_email');
    $this->post(route('orders.settings.rule', $other), ['sender_email' => $first->sender_email, 'company_id' => $first->company_id, 'owner_id' => $admin->id, 'enabled' => 1])->assertSessionHasNoErrors();
    $this->get(route('orders.rules.index', ['mailbox_id' => $other->id]))->assertOk()->assertDontSee('Klient numer 5');
});

test('rule editing and toggles are scoped to their mailbox and preserve all other rules', function () {
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $other = mailSettingsBox('inna@example.invalid');
    $client = mailSettingsClient();
    $rule = $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => true, 'hourly_rate_cents' => 10000]);
    $this->actingAs($admin)->get(route('orders.settings.rule.edit', [$box, $rule]))->assertOk()->assertSee('value="jan@example.invalid"', false)->assertSee('100.00');
    $data = ['sender_email' => 'nowy@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'hourly_rate' => '275,50', 'enabled' => 1];
    $this->put(route('orders.settings.rule.update', [$other, $rule]), $data)->assertNotFound();
    $this->get(route('orders.settings.rule.edit', [$other, $rule]))->assertNotFound();
    $this->patch(route('orders.settings.rule.status', [$other, $rule]), ['enabled' => 0])->assertNotFound();
    $this->put(route('orders.settings.rule.update', [$box, $rule]), $data)->assertSessionHasNoErrors();
    expect($rule->fresh()->sender_email)->toBe('nowy@example.invalid')->and($rule->fresh()->hourly_rate_cents)->toBe(27550);
    $this->patch(route('orders.settings.rule.status', [$box, $rule]), ['enabled' => 0])->assertSessionHasNoErrors();
    expect($rule->fresh()->enabled)->toBeFalse();
    $this->patch(route('orders.settings.rule.status', [$box, $rule]), ['enabled' => 1])->assertSessionHasNoErrors();
    expect($rule->fresh()->enabled)->toBeTrue();
    $this->assertDatabaseCount('legal_sender_rules', 1);
});

test('connection tests give actionable errors without leaking provider responses and save and test uses updated settings', function () {
    config(['orders.real_mail' => true]);
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldReceive('testIncoming')->once()->andThrow(new RuntimeException('Application-specific password required private-password private-login'));
    $provider->shouldReceive('testOutgoing')->once()->andReturnNull();
    $provider->shouldReceive('testIncoming')->once()->withArgs(fn ($mailbox) => $mailbox->imap_port === 143)->andReturnNull();
    $this->app->instance(MailProvider::class, $provider);
    $this->actingAs($admin)->post(route('orders.settings.test', [$box, 'imap']))->assertSessionHas('error');
    expect($box->fresh()->imap_test_status)->toContain('Gmail wymaga hasła aplikacji')->not->toContain('private-password')->not->toContain('private-login');
    $this->get(route('orders.settings', ['mailbox' => $box->id]))->assertOk()->assertSee('Edytuj połączenie')->assertDontSee('private-password');
    $this->post(route('orders.settings.test', [$box, 'smtp']))->assertSessionHas('success');
    expect($box->fresh()->smtp_test_status)->toStartWith('Połączenie poprawne');
    $data = array_replace(mailSettingsData(), ['imap_port' => 143, 'imap_encryption' => 'tls', 'after_save' => 'test_imap']);
    $this->put(route('orders.settings.mailbox.update', $box), $data)->assertSessionHas('success');
    expect($box->fresh()->imap_test_status)->toStartWith('Połączenie poprawne');
});

test('disabled real connections or paused mailbox or missing active rules never enqueue fetching', function () {
    Queue::fake();
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldNotReceive('testIncoming');
    $this->app->instance(MailProvider::class, $provider);
    $this->actingAs($admin)->post(route('orders.settings.test', [$box, 'imap']))->assertSessionHas('error');
    $this->post(route('orders.settings.sync', $box))->assertSessionHas('error');
    config(['orders.real_mail' => true]);
    $this->post(route('orders.settings.sync', $box))->assertSessionHas('error');
    $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => mailSettingsClient()->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $this->patch(route('orders.settings.mailbox.status', $box), ['enabled' => 0])->assertSessionHasNoErrors();
    $this->post(route('orders.settings.sync', $box))->assertSessionHas('error');
    Queue::assertNothingPushed();
    $this->patch(route('orders.settings.mailbox.status', $box), ['enabled' => 1])->assertSessionHasNoErrors();
    $this->post(route('orders.settings.sync', $box))->assertSessionHas('success');
    Queue::assertPushed(SyncOrderMailbox::class, fn ($job) => $job->mailboxId === $box->id);
});

test('unprivileged staff cannot read mailbox settings edit forms or mutate rules', function () {
    $box = mailSettingsBox();
    $admin = mailSettingsAdmin();
    $rule = $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => mailSettingsClient()->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $staff = User::factory()->create()->assignRole(Role::findOrCreate('lawyer'));
    $staff->givePermissionTo(Permission::findOrCreate('orders.view'));
    $this->actingAs($staff);
    foreach ([route('orders.settings'), route('orders.settings.mailbox.create'), route('orders.settings.mailbox.edit', $box), route('orders.settings.rule.create', $box), route('orders.settings.rule.edit', [$box, $rule])] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->put(route('orders.settings.mailbox.update', $box), mailSettingsData())->assertForbidden();
    $this->patch(route('orders.settings.rule.status', [$box, $rule]), ['enabled' => 0])->assertForbidden();
    expect($rule->fresh()->enabled)->toBeTrue();
});

test('mailbox deletion requires permission and confirmation and preserves imported case history', function () {
    Queue::fake();
    $admin = mailSettingsAdmin();
    $box = mailSettingsBox();
    $other = mailSettingsBox('inna@example.invalid');
    $rule = $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => mailSettingsClient()->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $message = app(OrderInbox::class)->ingest($box, ['source_key' => 'original', 'message_id' => 'original@example.invalid', 'sender' => 'jan@example.invalid', 'subject' => 'Umowa', 'body' => 'Przygotuj umowę', 'received_at' => now()]);
    $order = $message->order;
    $events = $order->events()->count();
    $staff = User::factory()->create()->assignRole(Role::findOrCreate('lawyer'));
    $staff->givePermissionTo(Permission::findOrCreate('orders.view'));
    $this->actingAs($staff)->delete(route('orders.settings.mailbox.destroy', $box), ['confirm_delete' => 1])->assertForbidden();
    $this->actingAs($admin)->get(route('orders.settings', ['mailbox' => $box->id]))->assertOk()->assertSee('Usuń skrzynkę');
    $this->delete(route('orders.settings.mailbox.destroy', $box))->assertSessionHasErrors('confirm_delete');
    expect($box->fresh()->enabled)->toBeTrue();
    $this->delete(route('orders.settings.mailbox.destroy', $box), ['confirm_delete' => 1])->assertRedirect(route('orders.settings'));
    expect(OrderMailbox::find($box->id))->toBeNull()->and($other->fresh()->enabled)->toBeTrue();
    $archived = OrderMailbox::withTrashed()->findOrFail($box->id);
    expect($archived->trashed())->toBeTrue()->and($archived->enabled)->toBeFalse()->and($archived->username)->toBe('')->and($archived->password)->toBe('');
    expect($rule->fresh())->toBeNull()->and($message->fresh()->body)->toBe('Przygotuj umowę')->and($order->fresh()->events()->count())->toBe($events);
    $this->get(route('orders.show', $order))->assertOk()->assertSee('Przygotuj umowę')->assertDontSee('Przygotuj odpowiedź');
    $this->post(route('orders.messages.reply', [$order, $message]), [])->assertStatus(422);
    $this->mock(MailProvider::class)->shouldNotReceive('receive');
    (new SyncOrderMailbox($box->id))->handle(app(OrderInbox::class));
    $this->get(route('orders.settings.mailbox.edit', $box))->assertNotFound();
    $this->post(route('orders.settings.mailbox'), array_replace(mailSettingsData(), ['password' => '']))->assertSessionHasErrors('password');
    $this->post(route('orders.settings.mailbox'), mailSettingsData())->assertSessionHasNoErrors();
    expect(OrderMailbox::where('email', $box->email)->firstOrFail()->id)->toBe($box->id)->and($box->fresh()->senderRules()->count())->toBe(0);
    $this->assertDatabaseCount('legal_mailboxes', 2);
    $this->assertDatabaseCount('legal_order_messages', 1);
});
