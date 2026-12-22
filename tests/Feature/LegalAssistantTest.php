<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Services\DefaultTemplates;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use App\Modules\Orders\Jobs\SendOrderReply;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderMailbox;
use App\Modules\Orders\Services\MailProvider;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    CompanySettings::create(['name' => 'Kancelaria testowa', 'short_name' => 'KMR', 'enabled_modules' => ['orders']]);
    Storage::fake('local');
    config(['document-engine.disk' => 'local']);
    Queue::fake();
});

test('assistant tiles scoped areas and separate case sections reuse existing mail and time records', function () {
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient przykładowy', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Przygotowanie umowy', 'owner_id' => $owner->id, 'company_id' => $client->id, 'due_date' => now()->addDays(2)]);
    $order->messages()->create(['sender' => 'klient@example.invalid', 'recipient' => 'kancelaria@example.invalid', 'subject' => 'Dane do umowy', 'body' => 'Proszę o przygotowanie umowy na podstawie przekazanych danych.', 'source_key' => 'test']);
    $order->times()->create(['user_id' => $owner->id, 'work_date' => today(), 'minutes' => 30, 'description' => 'Przygotowanie projektu']);
    $order->proceedings()->create(['court' => 'Sąd testowy', 'signature' => 'TEST/1', 'type' => 'Upadłość']);
    $this->actingAs($owner);
    $home = $this->get(route('orders.home'))->assertOk()->assertSee('Asystent kancelarii')->assertSee('Wymaga Twojej uwagi')->assertSee('Połączenie z KRZ')->assertSee('Kolejny etap');
    $case = $this->get(route('orders.show', $order))->assertOk()->assertSee('data-case-tabs', false)->assertSee('data-case-tab="documents"', false);
    foreach (['mail', 'time', 'proceedings', 'documents'] as $area) {
        $this->get(route('orders.area', $area))->assertOk();
    }
    app(DefaultTemplates::class)->install();
    $form = $this->get(route('document-engine.create', ['subject_type' => 'legal-order', 'subject_id' => $order->id]))->assertOk()->assertSee('Przygotuj DOCX i PDF');
    $template = DocumentTemplate::where('key', 'legal-letter')->first()->versions()->first();
    $this->post(route('document-engine.store'), ['subject_type' => 'legal-order', 'subject_id' => $order->id, 'title' => 'Pismo do klienta', 'template_version_id' => $template->id, 'values' => ['title' => 'Pismo', 'body' => 'Treść pisma.']])->assertSessionHasNoErrors();
    $document = GeneratedDocument::first();
    $this->get(route('document-engine.show', $document))->assertOk()->assertSee('Przygotowujemy pliki');
    if ($preview = getenv('LEGAL_ASSISTANT_PREVIEW')) {
        if (! is_dir($preview)) {
            mkdir($preview, 0700, true);
        }
        file_put_contents($preview.'/home.html', $home->getContent());
        file_put_contents($preview.'/case.html', $case->getContent());
        file_put_contents($preview.'/create.html', $form->getContent());
    }
    $stranger = User::factory()->create(['is_active' => true]);
    $role = Role::findOrCreate('assistant-viewer', 'web');
    $role->givePermissionTo(Permission::findOrCreate('orders.view', 'web'));
    $stranger->assignRole($role);
    $this->actingAs($stranger)->get(route('orders.home'))->assertOk()->assertDontSee('Przygotowanie umowy');
    foreach (['mail', 'time', 'proceedings', 'documents'] as $area) {
        $this->get(route('orders.area', $area))->assertOk()->assertDontSee('Dane do umowy')->assertDontSee('TEST/1')->assertDontSee('Pismo do klienta');
    }
    $this->get(route('document-engine.create', ['subject_type' => 'legal-order', 'subject_id' => $order->id]))->assertForbidden();
    $this->post(route('document-engine.store'), ['subject_type' => 'legal-order', 'subject_id' => $order->id])->assertForbidden();
});

test('approval is enforced when attaching documents and checked again before queued delivery', function () {
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Sprawa', 'owner_id' => $owner->id, 'company_id' => $client->id]);
    $box = OrderMailbox::create(['email' => 'biuro@example.invalid', 'imap_host' => 'imap.invalid', 'imap_port' => 993, 'smtp_host' => 'smtp.invalid', 'smtp_port' => 587, 'username' => 'login', 'password' => 'fake']);
    $incoming = $order->messages()->create(['mailbox_id' => $box->id, 'sender' => 'klient@example.invalid', 'recipient' => $box->email, 'subject' => 'Wiadomość', 'body' => 'Prośba', 'source_key' => 'request']);
    app(DefaultTemplates::class)->install();
    $template = DocumentTemplate::first()->versions()->first();
    $engine = app(DocumentEngine::class);
    $document = $engine->create('legal-order', $order->id, 'Dokument', $owner->id);
    $version = $engine->revise($document, $template, ['title' => 'Pismo', 'body' => ['Treść kompletna']], $owner->id, [], false);
    $pdf = '%PDF-1.7'.str_repeat(' test', 30);
    foreach (['pdf' => $pdf, 'docx' => 'test-docx'] as $format => $bytes) {
        Storage::disk('local')->put('test.'.$format, $bytes);
    }
    $version->update(['status' => 'ready', 'docx_path' => 'test.docx', 'pdf_path' => 'test.pdf', 'docx_sha256' => hash('sha256', 'test-docx'), 'pdf_sha256' => hash('sha256', $pdf)]);
    $send = ['subject' => 'Dokument', 'body' => 'W załączeniu dokument.', 'send_token' => (string) Str::uuid(), 'document_versions' => [$version->id]];
    $this->actingAs($owner)->post(route('orders.messages.reply', [$order, $incoming]), $send)->assertUnprocessable();
    $engine->approve($version, $owner->id);
    $this->post(route('orders.messages.reply', [$order, $incoming]), $send)->assertSessionHasNoErrors();
    $outgoing = $order->messages()->where('direction', 'outgoing')->firstOrFail();
    expect($outgoing->documentVersions)->toHaveCount(1);
    $engine->revise($document, $template, ['title' => 'Nowa treść', 'body' => ['Zmieniony dokument']], $owner->id, [], false);
    $provider = Mockery::mock(MailProvider::class);
    $provider->shouldNotReceive('send');
    (new SendOrderReply($outgoing->id))->handle($provider);
    expect($outgoing->fresh()->status)->toBe('failed');
});
