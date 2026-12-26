<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\OrderInbox;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function ruleAdministrator(string $role = 'admin'): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(Role::findOrCreate($role));
    $user->givePermissionTo(Permission::findOrCreate('orders.view'));

    return $user;
}

function ruleMailbox(string $email = 'office@example.invalid'): OrderMailbox
{
    return OrderMailbox::create(['email' => $email, 'imap_host' => 'private-imap.example.invalid', 'imap_port' => 993, 'imap_encryption' => 'ssl', 'smtp_host' => 'private-smtp.example.invalid', 'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'username' => 'PRIVATE_MAIL_LOGIN', 'password' => 'PRIVATE_MAIL_PASSWORD', 'enabled' => true, 'import_from' => '2020-01-01']);
}

function ruleClient(string $name = 'Klient reguły'): Company
{
    return Company::create(['name' => $name, 'company_type' => 'client', 'is_owner' => false, 'status' => 'active']);
}

beforeEach(function () {
    config(['orders.profile' => 'general', 'orders.real_mail' => false]);
    CompanySettings::create(['name' => 'Test reguł', 'enabled_modules' => ['dashboard', 'orders']]);
    Queue::fake();
});

test('administrator manages rules without access to mailbox configuration even with full operational permission', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $client = ruleClient();
    $this->actingAs($admin)->get(route('orders.rules.index'))->assertOk()->assertSee('Reguły poczty')->assertDontSee('PRIVATE_MAIL_')->assertDontSee('private-imap');
    $this->get(route('orders.rules.create', ['company_id' => $client->id]))->assertOk()->assertSee($box->email)->assertDontSee('PRIVATE_MAIL_')->assertDontSee('name="password"', false);
    $admin->givePermissionTo(Permission::findOrCreate('system.full_access'));
    $this->get(route('orders.settings'))->assertForbidden();
    $this->get(route('orders.settings.mailbox.create'))->assertForbidden();
    $this->get(route('orders.settings.mailbox.edit', $box))->assertForbidden();
    $this->post(route('orders.settings.mailbox'), ['email' => 'changed@example.invalid'])->assertForbidden();
    $this->put(route('orders.settings.mailbox.update', $box), ['email' => 'changed@example.invalid'])->assertForbidden();
    $this->delete(route('orders.settings.mailbox.destroy', $box), ['confirm_delete' => 1])->assertForbidden();
    $this->patch(route('orders.settings.mailbox.status', $box), ['enabled' => 0])->assertForbidden();
    $this->post(route('orders.settings.test', [$box, 'imap']))->assertForbidden();
    $this->post(route('orders.settings.import-range', $box), [])->assertForbidden();
    $this->post(route('orders.settings.ai'), ['enabled' => 0])->assertForbidden();
    expect($box->fresh()->email)->toBe('office@example.invalid')->and($box->fresh()->password)->toBe('PRIVATE_MAIL_PASSWORD');
    $this->actingAs(ruleAdministrator('superadmin'))->get(route('orders.settings.mailbox.edit', $box))->assertOk();
});

test('administrator can create edit pause and delete a client rule while preserving history and connection credentials', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $client = ruleClient();
    $data = ['mailbox_id' => $box->id, 'sender_email' => ' JAN@EXAMPLE.INVALID ', 'company_id' => $client->id, 'owner_id' => $admin->id, 'hourly_rate' => '150,50', 'enabled' => 1, 'return_to' => 'client', 'password' => 'DO_NOT_STORE'];
    $this->actingAs($admin)->post(route('orders.rules.store'), $data)->assertRedirect(route('orders.clients.show', $client));
    $rule = $box->senderRules()->firstOrFail();
    expect($rule->sender_email)->toBe('jan@example.invalid')->and($rule->hourly_rate_cents)->toBe(15050)->and($box->fresh()->password)->toBe('PRIVATE_MAIL_PASSWORD');
    $message = app(OrderInbox::class)->ingest($box, ['sender' => 'jan@example.invalid', 'source_key' => 'rule-first-mail', 'message_id' => 'first@example.invalid', 'subject' => 'Przygotuj umowę', 'body' => 'Dane do umowy', 'received_at' => now()]);
    expect($message)->not->toBeNull()->and($message->order->hourly_rate_cents)->toBe(15050);
    $data['sender_email'] = 'nowy@example.invalid';
    $data['hourly_rate'] = '250';
    $this->put(route('orders.rules.update', $rule), $data)->assertRedirect(route('orders.clients.show', $client));
    expect($rule->fresh()->sender_email)->toBe('nowy@example.invalid')->and($message->order->fresh()->hourly_rate_cents)->toBe(15050);
    $this->patch(route('orders.rules.status', $rule), ['enabled' => 0])->assertRedirect(route('orders.rules.index'));
    expect(app(OrderInbox::class)->accepted($box, 'nowy@example.invalid'))->toBeFalse();
    $this->patch(route('orders.rules.status', $rule), ['enabled' => 1])->assertRedirect();
    expect(app(OrderInbox::class)->accepted($box, 'nowy@example.invalid'))->toBeTrue();
    $this->delete(route('orders.rules.destroy', $rule))->assertSessionHasErrors('confirm_delete');
    $this->delete(route('orders.rules.destroy', $rule), ['confirm_delete' => 1, 'return_to' => 'client'])->assertRedirect(route('orders.clients.show', $client));
    expect($box->senderRules()->count())->toBe(0)->and(OrderMessage::whereKey($message->id)->exists())->toBeTrue()->and(LegalOrder::count())->toBe(1)
        ->and(app(OrderInbox::class)->accepted($box, 'nowy@example.invalid'))->toBeFalse()->and($box->fresh()->password)->toBe('PRIVATE_MAIL_PASSWORD');
});

test('client cards preselect the right company and never show rules belonging to another client', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $client = ruleClient('Pierwszy klient');
    $other = ruleClient('Drugi klient');
    $box->senderRules()->create(['sender_email' => 'first@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $box->senderRules()->create(['sender_email' => 'other@example.invalid', 'company_id' => $other->id, 'owner_id' => $admin->id, 'enabled' => true]);
    $page = $this->actingAs($admin)->get(route('orders.clients.show', $client))->assertOk()->assertSee('first@example.invalid')->assertDontSee('other@example.invalid')->assertSee('Dodaj regułę dla tego klienta');
    $form = $this->get(route('orders.rules.create', ['company_id' => $client->id, 'return_to' => 'client']))->assertOk();
    if ($preview = getenv('MAIL_RULES_QA')) {
        file_put_contents($preview.'/client.html', $page->getContent());
        file_put_contents($preview.'/form.html', $form->getContent());
        file_put_contents($preview.'/rules.html', $this->get(route('orders.rules.index'))->assertOk()->getContent());
    }
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$form->getContent());
    $xp = new DOMXPath($dom);
    expect($xp->query('//select[@name="company_id"]/option[@selected and @value="'.$client->id.'"]')->length)->toBe(1);
    $worker = ruleAdministrator('lawyer');
    LegalOrder::create(['title' => 'Własna sprawa', 'company_id' => $client->id, 'owner_id' => $worker->id]);
    $this->actingAs($worker)->get(route('orders.clients.show', $client))->assertOk()->assertDontSee('first@example.invalid')->assertDontSee('Dodaj regułę dla tego klienta');
    $this->get(route('orders.clients.show', $other))->assertNotFound();
});

test('rules validate company mailbox owner uniqueness and reject forged routing or redirect parameters', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $other = ruleMailbox('second@example.invalid');
    $client = ruleClient();
    $data = ['mailbox_id' => $box->id, 'sender_email' => 'jan@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => 1];
    $this->actingAs($admin)->post(route('orders.rules.store'), $data)->assertSessionHasNoErrors();
    $rule = $box->senderRules()->firstOrFail();
    $this->post(route('orders.rules.store'), array_replace($data, ['sender_email' => 'JAN@EXAMPLE.INVALID']))->assertSessionHasErrors('sender_email');
    $this->post(route('orders.rules.store'), array_replace($data, ['mailbox_id' => $other->id]))->assertSessionHasNoErrors();
    $this->put(route('orders.rules.update', $rule), array_replace($data, ['mailbox_id' => $other->id]))->assertSessionHasErrors('mailbox_id');
    $client->update(['archived_at' => now()]);
    $this->put(route('orders.rules.update', $rule), $data)->assertSessionHasErrors('company_id');
    $client->update(['archived_at' => null]);
    $outsider = ruleAdministrator('client_user');
    $this->put(route('orders.rules.update', $rule), array_replace($data, ['owner_id' => $outsider->id]))->assertSessionHasErrors('owner_id');
    $this->put(route('orders.rules.update', $rule), array_replace($data, ['return_to' => 'https://example.invalid']))->assertSessionHasErrors('return_to');
    $other->delete();
    $this->post(route('orders.rules.store'), array_replace($data, ['mailbox_id' => $other->id]))->assertSessionHasErrors('mailbox_id');
    $this->get(route('orders.settings.rule.edit', [$box, $rule]))->assertOk();
});

test('employees clients and read only administrators cannot manage routing even through legacy routes', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $client = ruleClient();
    $rule = $box->senderRules()->create(['sender_email' => 'jan@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => true]);
    foreach (['lawyer', 'client_admin', 'client_user', 'admin'] as $role) {
        $user = ruleAdministrator($role);
        if ($role === 'admin') {
            $user->givePermissionTo(Permission::findOrCreate('system.full_read_only'));
        }
        $this->actingAs($user)->get(route('orders.rules.index'))->assertForbidden();
        $this->get(route('orders.rules.edit', $rule))->assertForbidden();
        $this->patch(route('orders.rules.status', $rule), ['enabled' => 0])->assertForbidden();
        $this->delete(route('orders.rules.destroy', $rule), ['confirm_delete' => 1])->assertForbidden();
        $this->get(route('orders.settings.rule.create', $box))->assertForbidden();
        $this->patch(route('orders.settings.rule.status', [$box, $rule]), ['enabled' => 0])->assertForbidden();
    }
    expect($rule->fresh()->enabled)->toBeTrue();
});

test('rule sorting happens before pagination and filters are retained without exposing mailbox secrets', function () {
    $admin = ruleAdministrator();
    $box = ruleMailbox();
    $other = ruleMailbox('second@example.invalid');
    $client = ruleClient();
    for ($i = 1; $i <= 30; $i++) {
        $box->senderRules()->create(['sender_email' => sprintf('sender%02d@example.invalid', $i), 'company_id' => $client->id, 'owner_id' => $admin->id, 'hourly_rate_cents' => $i * 100, 'enabled' => true]);
    }
    $other->senderRules()->create(['sender_email' => 'unrelated@example.invalid', 'company_id' => $client->id, 'owner_id' => $admin->id, 'enabled' => false]);
    $url = route('orders.rules.index', ['mailbox_id' => $box->id, 'status' => 'active', 'sort' => 'rate', 'direction' => 'desc']);
    $page = $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('unrelated@example.invalid')->assertDontSee('PRIVATE_MAIL_');
    expect($page->viewData('rules')->total())->toBe(30)->and($page->viewData('rules')->first()->hourly_rate_cents)->toBe(3000)->and($page->viewData('rules')->last()->hourly_rate_cents)->toBe(600);
    $second = $this->get($url.'&page=2')->assertOk();
    expect($second->viewData('rules')->first()->hourly_rate_cents)->toBe(500);
    foreach (['client', 'sender', 'mailbox', 'owner', 'rate', 'status'] as $sort) {
        $this->get(route('orders.rules.index', ['sort' => $sort, 'direction' => 'asc']))->assertOk();
    }
    $this->getJson(route('orders.rules.index', ['sort' => 'password']))->assertUnprocessable();
    $this->getJson(route('orders.rules.index', ['direction' => 'DROP TABLE']))->assertUnprocessable();
});
