<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\User;
use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Services\DefaultTemplates;
use App\Modules\DocumentEngine\Services\DocumentEngine;
use App\Modules\DocumentEngine\Services\DocxTemplates;
use App\Modules\DocumentEngine\Services\LibreOfficePdf;
use App\Modules\Orders\Models\LegalOrder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

function documentEngineCase(): array
{
    $owner = User::factory()->create(['is_active' => true]);
    $owner->assignRole(Role::findOrCreate('superadmin', 'web'));
    $client = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);
    $order = LegalOrder::create(['title' => 'Sprawa testowa', 'owner_id' => $owner->id, 'company_id' => $client->id]);

    return [$owner, $order];
}

function documentEngineFixture(string $path): array
{
    $word = new PhpWord;
    $word->setDefaultFontName('Times New Roman');
    $word->setDefaultFontSize(12);
    $word->setDefaultParagraphStyle(['spaceAfter' => 80, 'widowControl' => true]);
    $word->addNumberingStyle('legal-list', ['type' => 'singleLevel', 'levels' => [['format' => 'decimal', 'text' => '%1.', 'left' => 360, 'hanging' => 240, 'tabPos' => 360]]]);
    $section = $word->addSection(['paperSize' => 'A4', 'marginTop' => 1417, 'marginBottom' => 1417, 'marginLeft' => 1417, 'marginRight' => 1417]);
    $section->addHeader()->addText('Kancelaria testowa');
    $section->addFooter()->addPreserveText('Strona {PAGE} z {NUMPAGES}');
    $section->addText('$'.'{title}', ['bold' => true], ['keepNext' => true]);
    foreach (['body', 'optional'] as $name) {
        $section->addText('$'.'{'.$name.'}');
        $section->addText('$'.'{'.$name.'.text}');
        $section->addText('$'.'{/'.$name.'}');
    }
    $section->addText('$'.'{points}');
    $section->addListItem('$'.'{points.text}', 0, null, 'legal-list');
    $section->addText('$'.'{/points}');
    $table = $section->addTable(['width' => 9000, 'unit' => 'dxa', 'layout' => 'fixed', 'borderSize' => 4, 'cellMargin' => 80]);
    $table->addRow(null, ['tblHeader' => true]);
    $table->addCell(6500)->addText('Opis');
    $table->addCell(2500)->addText('Kwota');
    $table->addRow();
    $table->addCell(6500)->addText('$'.'{items.description}');
    $table->addCell(2500)->addText('$'.'{items.amount}');
    IOFactory::createWriter($word, 'Word2007')->save($path);

    return [
        ['name' => 'title', 'label' => 'Tytuł', 'type' => 'text', 'required' => true],
        ['name' => 'body', 'label' => 'Treść', 'type' => 'paragraphs', 'required' => true],
        ['name' => 'optional', 'label' => 'Opcjonalny fragment', 'type' => 'section', 'required' => false],
        ['name' => 'points', 'label' => 'Lista', 'type' => 'numbered_list', 'required' => false],
        ['name' => 'items', 'label' => 'Pozycje', 'type' => 'table', 'required' => true, 'columns' => ['description', 'amount']],
    ];
}

beforeEach(function () {
    CompanySettings::create(['name' => 'Test', 'enabled_modules' => ['orders']]);
    config(['document-engine.disk' => 'local']);
    Storage::fake('local');
    Queue::fake();
});

test('editable template produces escaped paragraphs native numbering and multipage table without changing its layout', function () {
    $path = tempnam(sys_get_temp_dir(), 'template');
    $out = tempnam(sys_get_temp_dir(), 'result');
    try {
        $fields = documentEngineFixture($path);
        $template = DocumentTemplate::create(['name' => 'Zestawienie', 'key' => 'test-table']);
        $version = app(DocxTemplates::class)->publish($template, $path, $fields, 1);
        foreach ([1, 150] as $count) {
            $data = ['title' => 'Zażółć <tekst> & sprawdź', 'body' => array_fill(0, $count, 'Pełny akapit z polskimi znakami.'), 'optional' => '', 'points' => ['Pierwsza pozycja', 'Druga pozycja'],
                'items' => array_map(fn ($i) => ['description' => 'Pozycja '.$i, 'amount' => '100,00 zł'], range(1, $count))];
            app(DocxTemplates::class)->render($version, $data, $out);
            $zip = new ZipArchive;
            $zip->open($out);
            $xml = $zip->getFromName('word/document.xml');
            $dom = new DOMDocument;
            expect($dom->loadXML($xml))->toBeTrue();
            expect($xml)->toContain('Zażółć &lt;tekst&gt; &amp; sprawdź')->toContain('w:tblHeader')->toContain('w:numPr')->not->toContain('$'.'{');
            $xp = new DOMXPath($dom);
            $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            expect($xp->query('//w:tr')->length)->toBe($count + 1);
            expect($xml)->toContain('w:top="1417"')->not->toContain('w:type="page"')->not->toContain('w:pageBreakBefore');
            expect($zip->getFromName('word/header1.xml'))->toContain('Kancelaria testowa');
            expect($zip->getFromName('word/footer1.xml'))->toContain('PAGE');
            $zip->close();
        }
    } finally {
        @unlink($path);
        @unlink($out);
    }
});

test('document versions require complete current content explicit approval and private scoped access', function () {
    [$owner,$order] = documentEngineCase();
    app(DefaultTemplates::class)->install();
    $template = DocumentTemplate::where('key', 'legal-letter')->first()->versions()->first();
    $engine = app(DocumentEngine::class);
    $document = $engine->create('legal-order', $order->id, 'Pismo', $owner->id);
    $version = $engine->revise($document, $template, ['title' => 'Pismo', 'body' => ['[BRAK DANYCH: adres]']], $owner->id, [], false);
    expect(fn () => $engine->approve($version, $owner->id))->toThrow(ValidationException::class);
    $this->mock(LibreOfficePdf::class, function ($mock) {
        $mock->shouldReceive('convert')->andReturnUsing(function ($docx, $dir) {
            file_put_contents($dir.'/document.pdf', '%PDF-1.7'.str_repeat(' test PDF', 30));

            return $dir.'/document.pdf';
        });
    });
    $version = $engine->revise($document, $template, ['title' => 'Pismo', 'body' => ['Treść kompletna.']], $owner->id, [], false);
    $engine->render($version);
    $version->refresh();
    expect($version->status)->toBe('ready');
    $this->actingAs($owner)->post(route('document-engine.approve', [$document, $version]), [])->assertSessionHasErrors('confirmed');
    $this->post(route('document-engine.approve', [$document, $version]), ['confirmed' => 1])->assertSessionHasNoErrors();
    expect($version->fresh()->isApproved())->toBeTrue();
    $this->get(route('document-engine.download', [$document, $version, 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $stranger = User::factory()->create(['is_active' => true]);
    $role = Role::findOrCreate('limited-law', 'web');
    $role->givePermissionTo(Permission::findOrCreate('orders.view', 'web'));
    $stranger->assignRole($role);
    $this->actingAs($stranger)->get(route('document-engine.show', $document))->assertForbidden();
    $this->get(route('document-engine.download', [$document, $version, 'pdf']))->assertForbidden();
    $this->post(route('document-engine.approve', [$document, $version]), ['confirmed' => 1])->assertForbidden();
    $this->get(route('document-engine.templates'))->assertForbidden();
    $new = $engine->revise($document, $template, ['title' => 'Pismo', 'body' => ['Zmieniona treść.']], $owner->id, [], false);
    expect($new->approved_at)->toBeNull();
    expect(fn () => $engine->bytes($version->fresh(), 'pdf', true))->toThrow(HttpException::class);
    Storage::disk('local')->put($version->pdf_path, 'tampered');
    expect(fn () => $engine->bytes($version->fresh(), 'pdf'))->toThrow(HttpException::class);
});

test('template revisions preserve previous files and reject unknown fields external resources and missing variables', function () {
    $path = tempnam(sys_get_temp_dir(), 'template');
    try {
        app(DefaultTemplates::class)->build('letter', $path);
        $template = DocumentTemplate::create(['name' => 'Pismo', 'key' => 'revision-test']);
        $service = app(DocxTemplates::class);
        $first = $service->publish($template, $path, app(DefaultTemplates::class)->fields(), 1);
        $second = $service->publish($template, $path, app(DefaultTemplates::class)->fields(), 1);
        expect($second->number)->toBe(2)->and($first->path)->not->toBe($second->path);
        Storage::disk('local')->assertExists($first->path);
        expect(fn () => $service->inspect($path, [['name' => 'nonexistent', 'type' => 'text']]))->toThrow(ValidationException::class);
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('word/_rels/evil.rels', '<Relationships><Relationship TargetMode="External" Target="file:///etc/passwd"/></Relationships>');
        $zip->close();
        expect(fn () => $service->inspect($path, app(DefaultTemplates::class)->fields()))->toThrow(ValidationException::class);
    } finally {
        @unlink($path);
    }
});

test('real document converter renders short long and multipage table PDFs without empty pages', function () {
    $probe = new Process([config('document-engine.libreoffice'), '--version']);
    try {
        $probe->run();
    } catch (Throwable) {
        $probe = null;
    }
    if (! $probe || ! $probe->isSuccessful()) {
        if (getenv('REQUIRE_DOCUMENT_CONVERTER')) {
            $this->fail('LibreOffice is required in this job.');
        }
        $this->markTestSkipped('LibreOffice is not installed locally; required CI conversion job runs this test.');
    }
    $dir = storage_path('app/private/document-integration-'.Str::uuid());
    mkdir($dir, 0700, true);
    try {
        $fields = documentEngineFixture($dir.'/template.docx');
        $template = DocumentTemplate::create(['name' => 'PDF test', 'key' => 'pdf-test']);
        $version = app(DocxTemplates::class)->publish($template, $dir.'/template.docx', $fields, 1);
        foreach ([1, 120] as $count) {
            $data = ['title' => 'Dokument próbny', 'body' => array_fill(0, $count, 'Treść przykładowego akapitu z danymi klienta i polskimi znakami.'), 'optional' => '', 'points' => ['Pozycja pierwsza', 'Pozycja druga'],
                'items' => array_map(fn ($i) => ['description' => 'Wiersz '.$i.' — opis czynności', 'amount' => '100,00 zł'], range(1, $count))];
            app(DocxTemplates::class)->render($version, $data, $dir.'/document.docx');
            $pdf = app(LibreOfficePdf::class)->convert($dir.'/document.docx', $dir);
            $info = new Process(['pdfinfo', $pdf]);
            $info->mustRun();
            preg_match('/Pages:\s+(\d+)/', $info->getOutput(), $pages);
            expect((int) $pages[1])->toBeGreaterThanOrEqual($count === 1 ? 1 : 4);
            $text = new Process(['pdftotext', '-layout', $pdf, '-']);
            $text->mustRun();
            $output = $text->getOutput();
            expect($output)->toContain('Wiersz '.$count)->toContain('Kancelaria testowa')->toContain('Strona');
            foreach (explode("\f", rtrim($output, "\f\r\n")) as $page) {
                // A header/footer alone must not count as a useful page.
                $body = preg_replace('/Kancelaria testowa|Strona\s+\d+\s+z\s+\d+/u', '', $page);
                expect(mb_strlen(trim($body)))->toBeGreaterThan(10);
            }
        }
    } finally {
        (new Filesystem)->deleteDirectory($dir);
    }
});
