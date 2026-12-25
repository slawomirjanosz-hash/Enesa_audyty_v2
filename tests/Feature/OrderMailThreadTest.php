<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMessage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function threadWorker(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(Role::findOrCreate('lawyer'));
    $user->givePermissionTo(Permission::findOrCreate('orders.view'));

    return $user;
}

function threadCase(User $owner, string $title = 'Sprawa wątku'): LegalOrder
{
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);

    return LegalOrder::create(['title' => $title, 'company_id' => $client->id, 'owner_id' => $owner->id]);
}

function threadMail(LegalOrder $order, string $date, string $subject, array $extra = []): OrderMessage
{
    return $order->messages()->create($extra + ['source_key' => (string) Str::uuid(), 'sender' => 'client@example.invalid', 'recipient' => 'office@example.invalid',
        'subject' => $subject, 'body' => 'Treść '.$subject, 'received_at' => $date, 'direction' => 'incoming', 'status' => 'received']);
}

beforeEach(function () {
    config(['orders.profile' => 'general', 'orders.real_mail' => false]);
    CompanySettings::create(['name' => 'Test wątków', 'enabled_modules' => ['dashboard', 'orders']]);
    Queue::fake();
});

test('a case shows only the chronologically latest mail and keeps the full conversation collapsed', function () {
    $owner = threadWorker();
    $order = threadCase($owner);
    threadMail($order, '2026-12-01 10:00:00', 'Pierwsze pytanie');
    threadMail($order, '2026-12-02 10:00:00', 'Nasza odpowiedź', ['direction' => 'outgoing', 'status' => 'sent', 'received_at' => null, 'sent_at' => '2026-12-02 10:00:00']);
    $latest = threadMail($order, '2026-12-03 10:00:00', 'Dane uzupełnione');
    threadMail($order, '2026-11-30 10:00:00', 'Starszy mail pobrany później');
    $page = $this->actingAs($owner)->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk()->assertSee('Pokaż wcześniejszą korespondencję');
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$page->getContent());
    $xp = new DOMXPath($dom);
    $visible = $xp->query('//*[@data-latest-message]/article');
    expect($visible->length)->toBe(1)->and($visible->item(0)->getAttribute('id'))->toBe('message-'.$latest->id);
    expect($xp->query('//*[@data-message-history and not(@open)]')->length)->toBe(1)
        ->and($xp->query('//*[@data-message-history-list]/article')->length)->toBe(3)
        ->and($xp->query('//*[@data-message-history-list]//details[@data-message-body and @open]')->length)->toBe(0)
        ->and($xp->query('//*[@data-latest-message]//details[@data-message-body and @open]')->length)->toBe(1);
});

test('mailbox pagination counts conversations instead of individual mails and preserves case visibility', function () {
    $owner = threadWorker();
    $expected = [];
    for ($i = 1; $i <= 21; $i++) {
        $order = threadCase($owner, 'Sprawa '.$i);
        threadMail($order, '2026-12-01 10:00:00', 'Pytanie '.$i);
        $latest = threadMail($order, '2026-12-02 10:00:00', 'Odpowiedź '.$i);
        threadMail($order, '2026-11-01 10:00:00', 'Starsza historia '.$i);
        $expected[$order->id] = $latest->id;
    }
    $private = threadCase(threadWorker(), 'CUDZA SPRAWA');
    threadMail($private, '2026-12-25 10:00:00', 'POUFNY MAIL');
    $deleted = threadCase($owner, 'USUNIĘTA SPRAWA');
    threadMail($deleted, '2026-12-25 10:00:00', 'USUNIĘTY MAIL');
    $deleted->delete();
    $page = $this->actingAs($owner)->get(route('orders.area', 'mail'))->assertOk()->assertDontSee('POUFNY MAIL')->assertDontSee('USUNIĘTY MAIL')->assertSee('Wątek');
    $items = $page->viewData('items');
    expect($items->total())->toBe(21)->and($items->count())->toBe(20);
    foreach ($items as $item) {
        expect($item->id)->toBe($expected[$item->legal_order_id])->and($item->order->messages_count)->toBe(3);
    }
    $this->get(route('orders.area', ['area' => 'mail', 'page' => 2]))->assertOk();
});

test('messages with the same timestamp use their ids as a stable tie breaker', function () {
    $owner = threadWorker();
    $order = threadCase($owner);
    threadMail($order, '2026-12-01 10:00:00', 'Pierwsza');
    $second = threadMail($order, '2026-12-01 10:00:00', 'Druga');
    expect(OrderMessage::latestPerOrder()->pluck('id')->all())->toBe([$second->id]);
});

test('conversation displays a clean reply with the complete original closed and unchanged', function () {
    $owner = threadWorker();
    $order = threadCase($owner);
    $body = "Komplet danych przesłany.\n\nPozdrawiam\nJan\nNIP: 1234567890\nTel: 123456789";
    $message = threadMail($order, '2026-12-03 10:00:00', 'Dane', ['body' => $body]);
    $page = $this->actingAs($owner)->get(route('orders.show', [$order, 'tab' => 'messages']))->assertOk();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$page->getContent());
    $xp = new DOMXPath($dom);
    expect(trim($xp->query('//*[@data-conversation-text]')->item(0)->textContent))->toBe('Komplet danych przesłany.')
        ->and($xp->query('//details[@data-message-original and not(@open)]')->length)->toBe(1)
        ->and(trim($xp->query('//*[@data-original-text]')->item(0)->textContent))->toBe($body)
        ->and($message->fresh()->body)->toBe($body);
    $this->get(route('orders.area', 'mail'))->assertOk()->assertSee('Komplet danych przesłany.')->assertDontSee('1234567890');
});
