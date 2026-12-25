<?php

use App\Modules\Orders\Services\MailConversationText;

it('extracts replies without signatures and repeated history', function (string $body, string $expected, string $subject = '') {
    expect((new MailConversationText)->extract($body, $subject))->toBe($expected);
})->with([
    'polish signature' => ["Przesyłam komplet danych.\n\nZ poważaniem\nJan Kowalski\nNIP: 1234567890\nTel: 123456789\n\nW dniu 12 grudnia Jan napisał:\n> Stare pytanie", 'Przesyłam komplet danych.'],
    'gmail' => ["Tak, zgadzam się.\n\nOn Monday, Jan wrote:\n> Poprzedni mail", 'Tak, zgadzam się.'],
    'wrapped gmail' => ["Potwierdzam.\nW dniu 12 grudnia\nJan Kowalski napisał(a):\n> Historia", 'Potwierdzam.'],
    'outlook' => ["Gotowe.\nOd: Jan\nWysłano: wczoraj\nDo: Anna\nTemat: Umowa\nStara treść", 'Gotowe.'],
    'footer without signoff' => ["Dokument akceptuję.\n\nJan Kowalski\nKancelaria\nbiuro@example.invalid\nTel: 123456789\nNIP: 1234567890", 'Dokument akceptuję.'],
    'whitespace' => ["  Tak,   proszę.\r\n\r\n\r\nCena:  200 zł.  ", "Tak, proszę.\n\nCena: 200 zł."],
    'mobile' => ["Akceptuję.\nWysłano z iPhone", 'Akceptuję.'],
    'postscript' => ["Akceptuję.\nPozdrawiam\nJan\nP.S. Termin to piątek.", "Akceptuję.\n\nP.S. Termin to piątek."],
    'inline' => ["W dniu 12 grudnia Jan napisał:\n> Jaka cena?\n200 zł.\n> Jaki termin?\nPiątek.", "> Jaka cena?\n200 zł.\n> Jaki termin?\nPiątek."],
    'only signature' => ["Pozdrawiam\nJan", ''],
    'technical' => ['A=B9 abc_def YWJjZA==', 'A=B9 abc_def YWJjZA=='],
]);

it('keeps information provided as case data', function () {
    $body = "Dane do umowy:\n\nKupujący: Jan\nNIP: 1234567890\nREGON: 123456789\nPESEL: 12345678901\nCena: 200 zł\nIBAN: PL1234567890\nProszę dzwonić: 123456789\nDokument: https://example.invalid/umowa";
    expect((new MailConversationText)->extract($body))->toBe($body);
});

it('keeps forwarded evidence and a clause explicitly submitted for review', function () {
    $body = "Proszę przeanalizować klauzulę poufności:\nNiniejsza wiadomość jest poufna.";
    expect((new MailConversationText)->extract($body))->toBe($body);
    $forward = "Przekazuję.\nOn Monday, Jan wrote:\n> Ważne dane.";
    expect((new MailConversationText)->extract($forward, 'Fwd: Dokument'))->toBe($forward);
});
