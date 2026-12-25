<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Document;
use App\Models\User;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Services\DocxTemplates;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Jobs\PrepareOrderCaseDraft;
use App\Modules\Orders\Jobs\PrepareOrderTaskDraft;
use App\Modules\Orders\Jobs\SendOrderReply;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Models\OrderMessage;
use App\Modules\Orders\Services\OrderAnalyzer;
use App\Modules\Orders\Services\OrderDocumentEngine;
use App\Modules\Orders\Services\OrderDraftGenerator;
use App\Modules\Orders\Services\OrderTaskDrafts;
use App\Modules\Orders\Services\OrderTemplateDrafts;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function experienceWorker(): User
{
    $user = User::factory()->create(['is_active' => true]);
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));

    return $user;
}

function experienceCase(User $owner): array
{
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client', 'status' => 'active', 'is_owner' => false]);
    $order = LegalOrder::create(['title' => 'Umowa kupna-sprzedaży samochodu', 'company_id' => $client->id, 'owner_id' => $owner->id, 'status' => 'assessment']);
    $mailbox = OrderMailbox::firstOrCreate(['email' => 'biuro@example.invalid'], ['imap_host' => 'imap.example.invalid', 'imap_port' => 993, 'smtp_host' => 'smtp.example.invalid', 'smtp_port' => 587, 'username' => 'login', 'password' => 'private', 'enabled' => true]);
    $message = $order->messages()->create(['mailbox_id' => $mailbox->id, 'source_key' => 'fixture-'.$order->id, 'message_id' => 'request-'.$order->id.'@example.invalid', 'subject' => 'Proszę o umowę', 'body' => 'Proszę przygotować umowę kupna-sprzedaży samochodu. Cena: 25000 zł.', 'sender' => 'klient@example.invalid', 'recipient' => $mailbox->email, 'direction' => 'incoming', 'received_at' => now()]);
    $task = $order->tasks()->create(['title' => 'Przygotuj projekt umowy', 'description' => 'Umowa kupna-sprzedaży', 'assigned_to' => $owner->id, 'status' => 'proposed', 'source_key' => 'message:'.$message->id.':ai:0']);

    return [$order, $task, $message];
}

function experienceResponse(array $overrides = []): array
{
    return array_replace(['kind' => 'document', 'title' => 'Umowa kupna-sprzedaży', 'summary' => 'Przygotowano roboczy projekt. Uzupełnij dane stron.', 'content' => "UMOWA\nCena wynosi 25000 zł.\nSprzedający: [BRAK DANYCH: Dane sprzedającego]", 'missing_fields' => ['Dane sprzedającego', 'Numer VIN'], 'email_subject' => 'Dane do umowy', 'email_body' => "Dzień dobry,\nprosimy o dane sprzedającego i numer VIN."], $overrides);
}

function experienceFake(array $data): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode($data)]]])]);
}

beforeEach(function () {
    config(['orders.profile' => 'general', 'orders.real_mail' => false, 'orders.document_disk' => 's3', 'orders.ai.provider' => 'anthropic', 'orders.ai.model' => 'test-model', 'orders.ai.api_key' => 'test-key']);
    CompanySettings::create(['name' => 'Kancelaria testowa', 'enabled_modules' => ['dashboard', 'orders']]);
    OrderAiSetting::create(['id' => 1, 'enabled' => true]);
    Queue::fake();
    Http::preventStrayRequests();
    Storage::fake('s3');
});

test('case detail prioritizes actionable tasks and readable correspondence over the edit form', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $page = $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()
        ->assertSee('Najbliższe działanie w sprawie')->assertSee('Przygotuj dokument')->assertSee('Usuń zlecenie')->assertDontSee('TWÓJ NASTĘPNY KROK');
    $html = $page->getContent();
    expect(strpos($html, 'id="messages"'))->toBeLessThan(strpos($html, 'id="tasks"'));
    expect(strpos($html, 'id="messages"'))->toBeLessThan(strpos($html, 'id="overview"'));
    $this->put(route('orders.tasks.update', [$order, $task]), ['title' => $task->title, 'description' => $task->description, 'assigned_to' => $owner->id, 'status' => 'todo'])->assertSessionHasNoErrors();
    expect($task->fresh()->status)->toBe('todo');
});

test('draft requests are idempotent and produce a private Word file with missing data and an unsent reply', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $this->actingAs($owner)->post(route('orders.tasks.draft', [$order, $task]))->assertSessionHasNoErrors();
    $this->post(route('orders.tasks.draft', [$order, $task]))->assertSessionHasNoErrors();
    Queue::assertPushed(PrepareOrderTaskDraft::class, 1);
    $draft = $task->draft()->firstOrFail();
    experienceFake(experienceResponse());
    $job = new PrepareOrderTaskDraft($draft->id, $draft->request_token);
    $job->handle(new OrderDraftGenerator);
    $job->handle(new OrderDraftGenerator);
    $draft->refresh();
    expect($draft->status)->toBe('ready')->and($draft->version)->toBe(1)->and($draft->missing_fields)->toHaveCount(2);
    expect($task->fresh()->status)->toBe('proposed');
    expect(Document::withoutGlobalScopes()->where('legal_order_id', $order->id)->count())->toBe(1);
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
    Storage::disk('s3')->assertExists($draft->document->stored_path);
    $file = Storage::disk('s3')->path($draft->document->stored_path);
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    $xml = $zip->getFromName('word/document.xml');
    $header = $zip->getFromName('word/header1.xml');
    $zip->close();
    expect($xml)->toContain('Times New Roman');
    expect($xml)->toContain('[BRAK DANYCH: Dane sprzedającego]', '25000')->not->toContain('DANE DO UZUPEŁNIENIA');
    $this->get(route('orders.download', [$order, $draft->document]))->assertOk();
    $this->get(route('orders.tasks.draft.status', [$order, $task]))->assertOk()->assertJsonPath('status', 'ready');
    $this->get(route('orders.show', $order))->assertOk()->assertSee('Pobierz projekt Word')->assertSee('Gotowy mail z prośbą o brakujące dane')->assertSee('klient@example.invalid');
    Http::assertSentCount(2);
});

test('a complete draft needs no clarification email and regeneration preserves previous document versions', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    experienceFake(experienceResponse(['missing_fields' => [], 'content' => 'Uzgodniony tekst projektu.']));
    $service = new OrderTaskDrafts;
    $first = $service->request($task, $owner->id);
    (new PrepareOrderTaskDraft($first->id, $first->request_token))->handle(new OrderDraftGenerator);
    expect($first->fresh()->email_body)->toBeNull();
    $second = $service->request($task, $owner->id, true);
    (new PrepareOrderTaskDraft($second->id, $second->request_token))->handle(new OrderDraftGenerator);
    expect($second->fresh()->version)->toBe(2);
    expect(Document::withoutGlobalScopes()->where('legal_order_id', $order->id)->count())->toBe(2);
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
});

test('AI may decline non-document work and malformed or failed responses never produce a document', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $service = new OrderTaskDrafts;
    $draft = $service->request($task, $owner->id);
    experienceFake(experienceResponse(['kind' => 'unsupported', 'summary' => 'Spotkanie wymaga udziału prowadzącego.', 'content' => null, 'missing_fields' => []]));
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('unsupported');
    $draft = $service->request($task, $owner->id);
    experienceFake(experienceResponse(['email_subject' => "Subject\r\nBcc: other@example.invalid"]));
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('failed');
    $draft = $service->request($task, $owner->id);
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'PRIVATE-PROVIDER-RESPONSE'], 503)]);
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('failed')->and($draft->fresh()->summary)->not->toContain('PRIVATE-PROVIDER-RESPONSE');
    expect(Document::withoutGlobalScopes()->where('legal_order_id', $order->id)->count())->toBe(0);
});

test('draft creation viewing and download respect case boundaries and disabled AI', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $outsider = User::factory()->create(['is_active' => true]);
    $outsider->assignRole(Role::findOrCreate('lawyer', 'web'));
    $outsider->givePermissionTo(Permission::findOrCreate('orders.view', 'web'));
    $this->actingAs($outsider)->post(route('orders.tasks.draft', [$order, $task]))->assertNotFound();
    $this->get(route('orders.tasks.draft.status', [$order, $task]))->assertNotFound();
    $order->members()->attach($outsider);
    $this->post(route('orders.tasks.draft', [$order, $task]))->assertForbidden();
    $this->actingAs($owner);
    [$other] = experienceCase($owner);
    $this->post(route('orders.tasks.draft', [$other, $task]))->assertNotFound();
    OrderAiSetting::current()->update(['enabled' => false]);
    $this->post(route('orders.tasks.draft', [$order, $task]))->assertSessionHasErrors('ai');
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('a worker rechecks closure and revoked access before using AI', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $draft = (new OrderTaskDrafts)->request($task, $owner->id);
    $order->update(['status' => 'completed']);
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('failed');
    Http::assertNothingSent();
});

test('document tasks recognized during analysis automatically queue a draft without sending mail', function () {
    $owner = experienceWorker();
    [$order, $task, $message] = experienceCase($owner);
    $task->delete();
    $analyzer = Mockery::mock(OrderAnalyzer::class);
    $analyzer->shouldReceive('analyze')->once()->andReturn(['summary' => 'Prośba o umowę.', 'missing_fields' => [], 'document_requested' => true]);
    (new AnalyzeOrderMessage($message->id))->handle($analyzer);
    expect($order->tasks()->count())->toBe(0);
    Queue::assertPushed(PrepareOrderCaseDraft::class, 1);
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
});

test('missing markers always produce clarification questions and Word text is XML escaped', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    experienceFake(experienceResponse(['missing_fields' => [], 'email_subject' => null, 'email_body' => null,
        'content' => 'A & B <w:p> [BRAK DANYCH: Numer VIN]']));
    $generator = new OrderDraftGenerator;
    $data = $generator->generate($task);
    expect($data['missing_fields'])->toBe(['Numer VIN'])->and($data['email_body'])->toContain('Numer VIN');
    $binary = $generator->document($data);
    $path = tempnam(sys_get_temp_dir(), 'draft-test-');
    try {
        file_put_contents($path, $binary);
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $dom = new DOMDocument;
        expect($dom->loadXML($xml))->toBeTrue();
        expect($xml)->toContain('&amp;', '&lt;w:p&gt;');
    } finally {
        unlink($path);
    }
});

test('an interrupted worker exposes retry without overriding a newer request', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $service = new OrderTaskDrafts;
    $draft = $service->request($task, $owner->id);
    $oldJob = new PrepareOrderTaskDraft($draft->id, $draft->request_token);
    $oldJob->failed(new RuntimeException('PRIVATE-ERROR'));
    expect($draft->fresh()->status)->toBe('failed')->and($draft->fresh()->summary)->not->toContain('PRIVATE-ERROR');
    $draft = $service->request($task, $owner->id);
    $oldJob->failed(new RuntimeException('Old worker'));
    expect($draft->fresh()->status)->toBe('queued');
});

test('non-document tasks also get concrete guidance and a client clarification draft', function () {
    $owner = experienceWorker();
    [$order, $task, $message] = experienceCase($owner);
    $draft = (new OrderTaskDrafts)->request($task, $owner->id);
    experienceFake(experienceResponse(['kind' => 'unsupported', 'content' => null, 'summary' => 'Uzyskaj wezwanie przed omówieniem rozprawy.', 'missing_fields' => ['Wezwanie i data doręczenia'], 'recommended_actions' => ['Zweryfikuj sygnaturę i datę rozprawy po otrzymaniu wezwania', 'Uzgodnij termin rozmowy z klientem'], 'email_subject' => null, 'email_body' => null]));
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('unsupported')->and($draft->fresh()->email_body)->toContain('Wezwanie i data doręczenia')->and($draft->fresh()->recommended_actions)->toHaveCount(2);
    $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('Uzgodnij termin rozmowy')->assertSee('Gotowy mail z prośbą')->assertDontSee('To zadanie wymaga pracy prowadzącego');
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
    Queue::assertNotPushed(SendOrderReply::class);
});

test('a queued draft cannot run for a removed task and existing files remain available', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    $draft = (new OrderTaskDrafts)->request($task, $owner->id);
    $task->delete();
    (new PrepareOrderTaskDraft($draft->id, $draft->request_token))->handle(new OrderDraftGenerator);
    expect($draft->fresh()->status)->toBe('failed');
    Http::assertNothingSent();
});

test('task draft requests enforce the complete document and clarification JSON schema', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    experienceFake(experienceResponse());
    $data = (new OrderDraftGenerator)->generate($task);
    Http::assertSent(fn ($request) => $request['output_config']['format']['type'] === 'json_schema'
        && $request['output_config']['format']['schema']['additionalProperties'] === false
        && in_array('recommended_actions', $request['output_config']['format']['schema']['required'], true));
    expect($data['kind'])->toBe('document');
});

test('complete document data suppresses unnecessary email and shares the essential questions policy', function () {
    $owner = experienceWorker();
    [$order, $task] = experienceCase($owner);
    experienceFake(experienceResponse(['content' => 'Projekt na podstawie kompletnych danych stron i przedmiotu umowy.', 'missing_fields' => [], 'email_subject' => 'Pytanie poboczne', 'email_body' => 'Czy nadawca reprezentuje stronę?']));
    $data = (new OrderDraftGenerator)->generate($task);
    expect($data['email_subject'])->toBeNull()->and($data['email_body'])->toBeNull()->and($data['missing_fields'])->toBe([]);
    Http::assertSent(fn ($request) => str_contains($request['system'], 'nie generuj maila tylko po to') && str_contains($request['system'], 'Sam adres e-mail i nieopisana relacja nadawcy'));
});

test('one case document is generated privately without a persisted task or automatic outgoing email', function () {
    $owner = experienceWorker();
    [$order, $task, $message] = experienceCase($owner);
    $task->forceDelete();
    $this->actingAs($owner)->post(route('orders.case-draft.store', $order))->assertSessionHasNoErrors();
    $this->post(route('orders.case-draft.store', $order))->assertSessionHasNoErrors();
    Queue::assertPushed(PrepareOrderCaseDraft::class, 1);
    $draft = $order->caseDraft()->firstOrFail();
    experienceFake(experienceResponse(['missing_fields' => [], 'content' => 'Projekt umowy na podstawie korespondencji.']));
    $job = new PrepareOrderCaseDraft($draft->id, $draft->request_token);
    $job->handle(new OrderDraftGenerator);
    $job->handle(new OrderDraftGenerator);
    $draft->refresh();
    expect($draft->status)->toBe('ready')->and($draft->version)->toBe(1)->and($draft->email_body)->toBeNull()->and($order->tasks()->count())->toBe(0);
    Storage::disk('s3')->assertExists($draft->document->stored_path);
    $this->get(route('orders.show', $order))->assertOk()->assertSee('Sprawdź dokument i PDF');
    $message->update(['analysis_status' => 'done']);
    $this->getJson(route('orders.assistant.status', $order))->assertOk()->assertJsonPath('status', 'done');
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
    Http::assertSentCount(2);
});

test('essential missing data produces one clarification and no automatic case draft or task', function () {
    $owner = experienceWorker();
    [$order, $task, $message] = experienceCase($owner);
    $task->forceDelete();
    $analyzer = Mockery::mock(OrderAnalyzer::class);
    $analyzer->shouldReceive('analyze')->once()->andReturn(['summary' => 'Potrzebny VIN', 'missing_fields' => ['VIN'], 'email_subject' => 'Dane do umowy', 'email_body' => 'Proszę podać VIN.', 'next_steps' => [['action' => 'Uzyskaj VIN', 'reason' => 'Identyfikacja auta']], 'document_requested' => true]);
    $job = new AnalyzeOrderMessage($message->id);
    $job->handle($analyzer);
    $job->handle($analyzer);
    expect($order->tasks()->count())->toBe(0)->and($order->caseDraft()->count())->toBe(0);
    Queue::assertNotPushed(PrepareOrderCaseDraft::class);
    Queue::assertNotPushed(SendOrderReply::class);
    $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('Gotowa prośba do klienta')->assertSee('Proszę podać VIN.');
});

function experienceFirmTemplate(): DocumentTemplateVersion
{
    $template = DocumentTemplate::create(['key' => 'firm-test-letter', 'name' => 'Pismo według wzoru kancelarii', 'active' => true]);
    $word = new PhpWord;
    $section = $word->addSection();
    $section->addHeader()->addText('Papier firmowy kancelarii', ['bold' => true]);
    $section->addText('STAŁA TREŚĆ WZORU', ['bold' => true]);
    $section->addText('${client_name}');
    $section->addText('Sygnatura: ${reference}');
    $section->addText('Kwota potwierdzona przez prowadzącego: ${amount}');
    $path = tempnam(sys_get_temp_dir(), 'firm-template-');
    try {
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return app(DocxTemplates::class)->publish($template, $path, [
            ['name' => 'client_name', 'label' => 'Nazwa osoby', 'type' => 'text', 'required' => true],
            ['name' => 'reference', 'label' => 'Sygnatura', 'type' => 'text', 'required' => true],
            ['name' => 'amount', 'label' => 'Potwierdzona kwota', 'type' => 'text', 'required' => true],
        ], experienceWorker()->id, 'Wzór testowy. Zachować stałą treść i nagłówek.');
    } finally {
        @unlink($path);
    }
}

test('AI fills a private firm template without rewriting fixed clauses or producing a clarification email', function () {
    $owner = experienceWorker();
    [$order] = experienceCase($owner);
    $template = experienceFirmTemplate();
    experienceFake(['template_version_id' => $template->id, 'values' => [['name' => 'client_name', 'value' => 'A & B <test>'], ['name' => 'reference', 'value' => 'TEST/2026'], ['name' => 'amount', 'value' => null]]]);
    $data = app(OrderTemplateDrafts::class)->generate($order, $template->id);
    expect($data['content'])->toContain('STAŁA TREŚĆ WZORU', 'A & B <test>', '[BRAK DANYCH: Potwierdzona kwota]')
        ->and($data['email_body'])->toBeNull()->and($data['missing_fields'])->toBe(['Potwierdzona kwota']);
    $prepared = app(OrderDocumentEngine::class)->prepare($order, $data, $owner->id);
    expect($prepared['version']->document_template_version_id)->toBe($template->id)->and($prepared['version']->missing_fields)->toBe(['Potwierdzona kwota']);
    $path = tempnam(sys_get_temp_dir(), 'firm-result-');
    try {
        file_put_contents($path, $prepared['binary']);
        $zip = new ZipArchive;
        $zip->open($path);
        expect($zip->getFromName('word/document.xml'))->toContain('STAŁA TREŚĆ WZORU', 'A &amp; B &lt;test&gt;')->not->toContain('${');
        $source = new ZipArchive;
        $sourcePath = Storage::disk($template->disk)->path($template->path);
        $source->open($sourcePath);
        expect($zip->getFromName('word/styles.xml'))->toBe($source->getFromName('word/styles.xml'));
        $source->close();
        $zip->close();
    } finally {
        @unlink($path);
    }
    expect(OrderMessage::where('direction', 'outgoing')->count())->toBe(0);
    Http::assertSentCount(1);
});

test('an unsuitable firm template falls back without inventing fields and disabled versions are rejected', function () {
    $owner = experienceWorker();
    [$order] = experienceCase($owner);
    $template = experienceFirmTemplate();
    experienceFake(['template_version_id' => null, 'values' => []]);
    expect(app(OrderTemplateDrafts::class)->generate($order))->toBeNull();
    $template->template->update(['active' => false]);
    expect(fn () => app(OrderTemplateDrafts::class)->generate($order, $template->id))->toThrow(ValidationException::class);
    Http::assertSentCount(1);
});

test('the case template selector queues the selected version and rejects stale or inaccessible requests', function () {
    $owner = experienceWorker();
    [$order] = experienceCase($owner);
    $template = experienceFirmTemplate();
    $this->actingAs($owner)->get(route('orders.show', $order))->assertOk()->assertSee('Szablon dokumentu')->assertSee($template->template->name);
    $this->post(route('orders.case-draft.store', $order), ['template_version_id' => $template->id])->assertSessionHasNoErrors();
    Queue::assertPushed(PrepareOrderCaseDraft::class, fn ($job) => $job->templateVersionId === $template->id);
    $this->post(route('orders.case-draft.store', $order), ['template_version_id' => 999999])->assertSessionHasErrors('template_version_id');
    $outsider = User::factory()->create(['is_active' => true]);
    $outsider->assignRole(Role::findOrCreate('lawyer'));
    $outsider->givePermissionTo(Permission::findOrCreate('orders.view'));
    $this->actingAs($outsider)->post(route('orders.case-draft.store', $order), ['template_version_id' => $template->id])->assertNotFound();
});

test('AI cannot replace a forced template or inject unknown fields into its payload', function () {
    $owner = experienceWorker();
    [$order] = experienceCase($owner);
    $template = experienceFirmTemplate();
    experienceFake(['template_version_id' => $template->id, 'values' => [['name' => 'not_in_template', 'value' => 'Injected']]]);
    expect(fn () => app(OrderTemplateDrafts::class)->generate($order, $template->id))->toThrow(ValidationException::class);
    expect(GeneratedDocument::count())->toBe(0);
});
