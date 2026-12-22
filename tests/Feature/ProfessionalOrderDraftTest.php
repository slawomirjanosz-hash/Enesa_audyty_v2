<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Services\OrderCaseContext;
use App\Modules\Orders\Services\OrderDraftDocument;
use App\Modules\Orders\Services\OrderDraftGenerator;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

function professionalLayout(string $type = 'agreement'): array
{
    return ['type' => $type, 'date_line' => 'Miasto, 21 grudnia 2026 r.', 'sender_lines' => $type === 'letter' ? ['Jan Przykładowy', 'ul. Fikcyjna 1', '00-001 Miasto'] : [],
        'addressee_lines' => $type === 'letter' ? ['Biuro Testowe', 'ul. Przykładowa 2', '00-002 Miasto'] : [], 'reference_lines' => [],
        'salutation' => $type === 'letter' ? 'Szanowni Państwo,' : null,
        'parties' => $type === 'agreement' ? [['role' => 'Sprzedający', 'lines' => ['Jan Przykładowy', 'ul. Fikcyjna 1, 00-001 Miasto']], ['role' => 'Kupujący', 'lines' => ['Anna Testowa', 'ul. Przykładowa 2, 00-002 Miasto']]] : [],
        'sections' => [['heading' => $type === 'agreement' ? '§ 1. Przedmiot umowy' : null, 'paragraphs' => ['Dokument przygotowano na podstawie danych przekazanych w korespondencji.']],
            ['heading' => $type === 'agreement' ? '§ 2. Cena i płatność' : null, 'paragraphs' => ['Ustalona cena wynosi 25 000 zł, płatne przelewem.']]],
        'signature_lines' => $type === 'agreement' ? ['Sprzedający', 'Kupujący'] : ['Jan Przykładowy']];
}

function professionalResponse(array $overrides = []): array
{
    return array_replace(['kind' => 'document', 'title' => 'Umowa kupna-sprzedaży', 'summary' => 'Projekt wykorzystuje przekazane dane.', 'content' => null,
        'missing_fields' => [], 'recommended_actions' => ['Sprawdź projekt przed wykorzystaniem.'], 'email_subject' => null, 'email_body' => null,
        'document_layout' => professionalLayout()], $overrides);
}

function professionalEnvelope(array $data): array
{
    return ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($data)]]];
}

beforeEach(function () {
    config(['orders.ai.provider' => 'anthropic', 'orders.ai.model' => 'test-model', 'orders.ai.api_key' => 'test-key']);
    CompanySettings::create(['name' => 'Kancelaria testowa', 'enabled_modules' => ['dashboard', 'orders']]);
    OrderAiSetting::create(['id' => 1, 'enabled' => true]);
    Http::preventStrayRequests();
});

test('latest complete answers are included in chronological order without old AI tasks or other case data', function () {
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient', 'company_type' => 'client', 'postcode' => '00-001', 'city' => 'Miasto']);
    $order = LegalOrder::create(['title' => 'Przygotowanie umowy', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $original = $order->messages()->create(['source_key' => 'original', 'sender' => 'klient@example.invalid', 'subject' => 'Umowa', 'body' => 'Proszę o umowę.', 'direction' => 'incoming', 'received_at' => now()->subDays(2)] + ['recipient' => 'biuro@example.invalid', 'subject' => 'Wiadomość testowa']);
    $question = $order->messages()->create(['source_key' => 'question', 'sender' => 'biuro@example.invalid', 'subject' => 'Dane', 'body' => 'Prosimy o dane stron.', 'direction' => 'outgoing', 'status' => 'sent', 'sent_at' => now()->subDay()] + ['recipient' => 'biuro@example.invalid', 'subject' => 'Wiadomość testowa']);
    $answer = $order->messages()->create(['source_key' => 'answer', 'sender' => 'klient@example.invalid', 'subject' => 'Pełna odpowiedź', 'body' => str_repeat('Wcześniejsza korespondencja. ', 350).'Sprzedający: Jan Przykładowy. Kupujący: Anna Testowa. Cena: 25000 zł. Warunki: przelew.', 'direction' => 'incoming', 'received_at' => now()] + ['recipient' => 'biuro@example.invalid', 'subject' => 'Wiadomość testowa']);
    $order->messages()->create(['source_key' => 'not-sent', 'sender' => 'biuro@example.invalid', 'body' => 'UNSENT_DRAFT_SECRET', 'direction' => 'outgoing', 'status' => 'queued'] + ['recipient' => 'biuro@example.invalid', 'subject' => 'Wiadomość testowa']);
    $order->tasks()->create(['title' => 'Dawna propozycja AI', 'description' => 'OLD_AI_MISSING_ASSUMPTIONS', 'status' => 'proposed']);
    $other = LegalOrder::create(['title' => 'Inna sprawa', 'company_id' => $client->id, 'owner_id' => $owner->id]);
    $other->messages()->create(['source_key' => 'private', 'sender' => 'inny@example.invalid', 'body' => 'OTHER_CASE_SECRET'] + ['recipient' => 'biuro@example.invalid', 'subject' => 'Wiadomość testowa']);
    $context = (new OrderCaseContext)->forDraft($order);
    expect(array_column($context['messages'], 'id'))->toBe([$original->id, $question->id, $answer->id]);
    expect($context['messages'][2]['body'])->toContain('Cena: 25000 zł')->and($context['messages'][2]['body_truncated'])->toBeFalse();
    expect(json_encode($context))->not->toContain('OLD_AI_MISSING_ASSUMPTIONS', 'OTHER_CASE_SECRET', 'UNSENT_DRAFT_SECRET');
    expect($context['client_record']['postcode'])->toBe('00-001');
    $task = $order->tasks()->create(['title' => 'Sporządź umowę', 'status' => 'todo']);
    Http::fake(['api.anthropic.com/*' => Http::sequence()->push(professionalEnvelope(professionalResponse(['missing_fields' => ['Forma podpisu', 'Układ załączników'], 'email_subject' => 'Kolejne pytania', 'email_body' => 'Proszę o kolejne informacje.'])))
        ->push(professionalEnvelope(professionalResponse()))]);
    $result = (new OrderDraftGenerator)->generate($task);
    expect($result['missing_fields'])->toBe([])->and($result['email_body'])->toBeNull()->and($result['content'])->toContain('Jan Przykładowy', 'Anna Testowa', '25 000 zł')->not->toContain('Układ załączników');
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => str_contains($request['system'], 'KONTROLA REDAKCYJNA PRZED ZAPISEM') && str_contains($request['messages'][0]['content'], 'Cena: 25000 zł'));
});

test('formal Word output uses one twelve point black font and keeps questions out of the document', function () {
    $renderer = new OrderDraftDocument;
    foreach (['letter', 'agreement'] as $type) {
        $data = professionalResponse(['title' => $type === 'letter' ? 'Potwierdzenie otrzymania dokumentów' : 'Umowa kupna-sprzedaży',
            'document_layout' => professionalLayout($type), 'missing_fields' => ['Wewnętrzna uwaga do sprawdzenia'], 'email_body' => 'PYTANIE_DO_KLIENTA']);
        $binary = $renderer->render($data);
        $path = tempnam(sys_get_temp_dir(), 'professional-test-');
        try {
            file_put_contents($path, $binary);
            $zip = new ZipArchive;
            expect($zip->open($path))->toBeTrue();
            $xml = $zip->getFromName('word/document.xml');
            $styles = $zip->getFromName('word/styles.xml');
            $header = $zip->getFromName('word/header1.xml');
            $footer = $zip->getFromName('word/footer1.xml');
            $zip->close();
            foreach ([$xml, $styles, $header, $footer] as $part) {
                $dom = new DOMDocument;
                expect($dom->loadXML($part))->toBeTrue();
                $xpath = new DOMXPath($dom);
                $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                foreach ($xpath->query('//w:rFonts/@w:ascii | //w:rFonts/@w:hAnsi') as $font) {
                    expect($font->nodeValue)->toBe('Times New Roman');
                }
                foreach ($xpath->query('//w:sz/@w:val') as $size) {
                    expect($size->nodeValue)->toBe('24');
                }
            }
            expect($xml)->not->toContain('DANE DO UZUPEŁNIENIA', 'PYTANIE_DO_KLIENTA', 'Wewnętrzna uwaga', 'Materiał przygotowany przez AI');
            expect($styles)->toContain('Times New Roman', 'w:line="360"');
            expect($xml)->toContain('w:top="1417"', 'w:left="1417"');
            expect($header)->toContain('PROJEKT ROBOCZY');
            expect($footer)->toContain('PAGE', 'NUMPAGES');
            if ($type === 'letter') {
                expect($xml)->toContain('Biuro Testowe', 'w:left="4536"');
            } else {
                expect($xml)->toContain('Sprzedający', 'Kupujący', 'w:before="900"');
            }
            if ($directory = getenv('LEGAL_DRAFT_PREVIEW_DIR')) {
                file_put_contents($directory.'/'.$type.'.docx', $binary);
            }
        } finally {
            unlink($path);
        }
    }
});
