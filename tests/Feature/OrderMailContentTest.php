<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\MailContent;
use App\Modules\Orders\Services\OrderCaseContext;
use App\Modules\Orders\Services\OrderInbox;
use App\Modules\Orders\Services\OrderMailNormalizer;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Message;

test('MIME subjects decode Windows Polish UTF8 base64 and folded words without changing ordinary underscores', function () {
    $decoder = app(MailContent::class);
    expect($decoder->header('=?windows-1250?Q?=AFyczenia_=9Cwi=B9teczne?='))->toBe('Życzenia świąteczne');
    expect($decoder->header('=?windows-1250?Q?prosze_o_wykonanie_umowy_sprzeda=BFy?='))->toBe('prosze o wykonanie umowy sprzedaży');
    expect($decoder->header('=?utf-8?Q?Re:_Uzupe=C5=82nienie_danych_=E2=80=93_pro=C5=9Bba?='))->toBe('Re: Uzupełnienie danych – prośba');
    $word = '=?UTF-8?B?'.base64_encode('Zażółć gęślą jaźń').'?=';
    expect($decoder->header($word))->toBe('Zażółć gęślą jaźń');
    expect($decoder->header("=?UTF-8?Q?Pierwszy_?=\r\n\t=?UTF-8?Q?drugi?="))->toBe('Pierwszy drugi');
    expect($decoder->header('Umowa_nr_1 — cena = 100'))->toBe('Umowa_nr_1 — cena = 100');
    expect($decoder->rawSubject("From: a@example.invalid\r\nSubject: ".$word."\r\n\t=?UTF-8?Q?_dalej?=\r\nDate: x"))->toBe($word.' =?UTF-8?Q?_dalej?=');
});

test('real MIME parser decodes transfer encoding and declared Windows charset once', function () {
    $text = "Dzień dobry,\r\n\r\nZażółć gęślą jaźń.\r\nCena = 100 zł.";
    foreach (['quoted-printable', 'base64'] as $encoding) {
        $bytes = iconv('UTF-8', 'Windows-1250', $text);
        $encoded = $encoding === 'base64' ? base64_encode($bytes) : quoted_printable_encode($bytes);
        $raw = "From: client@example.invalid\r\nTo: office@example.invalid\r\nSubject: =?windows-1250?Q?=AFyczenia_=9Cwi=B9teczne?=\r\nDate: Fri, 25 Dec 2026 10:00:00 +0100\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=windows-1250\r\nContent-Transfer-Encoding: ".$encoding."\r\n\r\n".$encoded;
        $mail = Message::fromString($raw, Config::make(['decoding' => ['options' => ['header' => 'iconv']]]));
        expect((string) $mail->getSubject())->toBe('Życzenia świąteczne');
        expect(app(MailContent::class)->body($mail->getTextBody(), $mail->getHTMLBody()))->toBe(str_replace("\r\n", "\n", $text));
    }
});

test('HTML only mail keeps paragraphs lists tables and Polish entities without displaying scripts or loading images', function () {
    $html = '<html><head><style>.x{color:red}</style></head><body><p>Dzień dobry,</p><p>Zażółć &amp; sprawdź<br>Druga linia</p><ul><li>Kupujący</li><li>Sprzedający</li></ul><table><tr><td>Cena</td><td>100&nbsp;zł</td></tr></table><script>alert(1)</script><div style="display:none">tracking secret</div><img src="https://tracking.example.invalid/pixel"></body></html>';
    $text = app(MailContent::class)->body(null, $html);
    expect($text)->toContain("Dzień dobry,\n\nZażółć & sprawdź\nDruga linia")->toContain('• Kupujący')->toContain('• Sprzedający')->toContain("Cena\t100 zł")
        ->not->toContain('alert', 'tracking', 'color:red', '<p>');
    $plain = "Literal A=B9, YWJjZA==, &amp;, kod_nr_1\r\nDruga linia";
    expect(app(MailContent::class)->body($plain, $html))->toBe(str_replace("\r\n", "\n", $plain));
});

test('repair preserves original source and manually edited case names without duplicate records AI jobs or attachments', function () {
    Queue::fake();
    CompanySettings::create(['name' => 'Test', 'enabled_modules' => ['orders']]);
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient', 'company_type' => 'client']);
    $box = OrderMailbox::create(['email' => 'office@example.invalid', 'imap_host' => 'imap.invalid', 'imap_port' => 993, 'smtp_host' => 'smtp.invalid', 'smtp_port' => 587, 'username' => 'login', 'password' => 'fake', 'import_from' => '2026-01-01']);
    $box->senderRules()->create(['sender_email' => 'client@example.invalid', 'company_id' => $client->id, 'owner_id' => $owner->id, 'enabled' => true]);
    $encoded = '=?windows-1250?Q?prosze_o_wykonanie_umowy_sprzeda=BFy?=';
    $html = '<p>Dzień dobry,</p><p>Proszę o umowę.</p>';
    $order = LegalOrder::create(['title' => $encoded, 'description' => strip_tags($html), 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $message = $order->messages()->create(['mailbox_id' => $box->id, 'source_key' => 'stable-source', 'message_id' => 'stable@example.invalid', 'sender' => 'client@example.invalid', 'recipient' => $box->email, 'subject' => $encoded, 'body' => strip_tags($html), 'raw_headers' => 'Subject: '.$encoded]);
    $original = $message->only(['body', 'subject', 'raw_headers', 'source_key', 'message_id', 'legal_order_id']);
    $this->artisan('orders:normalize-mail')->assertSuccessful();
    expect($message->fresh()->subject)->toBe($encoded);
    $this->artisan('orders:normalize-mail --apply')->assertSuccessful();
    expect($message->fresh()->subject)->toBe('prosze o wykonanie umowy sprzedaży');
    expect($order->fresh()->title)->toBe('prosze o wykonanie umowy sprzedaży');
    $order->update(['title' => 'Moja własna nazwa sprawy']);
    $data = ['source_key' => 'stable-source', 'message_id' => $message->message_id, 'sender' => $message->sender, 'subject' => $encoded, 'body' => strip_tags($html), 'raw_headers' => 'Subject: '.$encoded, 'text_body' => '', 'html_body' => $html, 'received_at' => '2026-12-25 10:00:00', 'attachments' => []];
    app(OrderInbox::class)->ingest($box, $data);
    $message->refresh();
    expect($message->body)->toBe("Dzień dobry,\n\nProszę o umowę.");
    expect($message->mail_content['html'])->toBe($html);
    expect($message->mail_content['previous_import'])->toBe(['subject' => $encoded, 'body' => $original['body']]);
    expect($message->raw_headers)->toBe($original['raw_headers']);
    expect($order->fresh()->title)->toBe('Moja własna nazwa sprawy');
    expect($order->fresh()->description)->toBe($message->body);
    expect(OrderMessage::count())->toBe(1)->and(LegalOrder::count())->toBe(1);
    expect(app(OrderMailNormalizer::class)->repair($message, $data))->toBeFalse();
    Queue::assertNothingPushed();
    $this->actingAs($owner)->get(route('orders.area', 'mail'))->assertOk()->assertSee('prosze o wykonanie umowy sprzedaży')->assertSee('#message-'.$message->id, false)->assertSee('Fragment:')->assertSee('Sprawa:')->assertDontSee('=?windows');
    $next = app(OrderInbox::class)->ingest($box, array_replace($data, ['source_key' => 'second-message', 'message_id' => 'second@example.invalid',
        'subject' => '=?UTF-8?Q?Pe=C5=82ne_dane?=', 'raw_headers' => 'Subject: =?UTF-8?Q?Pe=C5=82ne_dane?=', 'text_body' => "Nowa treść\nDruga linia", 'html_body' => null]));
    expect($next->subject)->toBe('Pełne dane')->and($next->order->title)->toBe('Pełne dane');
    $context = app(OrderCaseContext::class)->forDraft($next->order);
    expect($context['messages'][0]['subject'])->toBe('Pełne dane')->and($context['messages'][0]['body'])->toBe("Nowa treść\nDruga linia");
    Queue::assertPushed(AnalyzeOrderMessage::class, 1);
});

test('new imported MIME subject is canonical in both message and AI case context', function () {
    $data = app(OrderMailNormalizer::class)->incoming(['subject' => '=?UTF-8?Q?Pe=C5=82ne_dane?=', 'body' => "Dane kompletne\nPodpis"]);
    expect($data['subject'])->toBe('Pełne dane')->and($data['body'])->toBe("Dane kompletne\nPodpis")->and($data['mail_content']['version'])->toBe(MailContent::VERSION);
});
