<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\User;
use Smalot\PdfParser\Parser;

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);
    CompanySettings::create(['name' => 'Firma testowa', 'primary_color' => '#204060']);
    $company = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);
    $this->sellingPriceOffer = Offer::create([
        'company_id' => $company->id, 'offer_number' => 'OF-CENA-SPRZEDAZY', 'status' => 'w_toku',
        'offer_title' => 'Oferta prac audytowych', 'show_unit_prices' => true, 'show_total' => true,
        'price_sections' => [
            ['name' => 'Zakres podstawowy', 'rows' => [
                ['opis' => 'Audyt energetyczny', 'ilosc' => 1, 'jedn' => 'szt.', 'cena_jedn' => 10000, 'z_narzutem' => 12000],
                ['opis' => 'Analiza dokumentacji', 'ilosc' => 2, 'jedn' => 'kpl', 'cena_jedn' => 3750, 'z_narzutem' => 9000],
            ]],
            ['name' => 'Zakres dodatkowy', 'rows' => [
                ['opis' => 'Konsultacje', 'ilosc' => 0.25, 'jedn' => 'godz', 'cena_jedn' => 4000, 'z_narzutem' => 1200],
                ['opis' => 'Pomiary', 'ilosc' => 3, 'jedn' => 'szt.', 'cena_jedn' => 99.99, 'z_narzutem' => 359.964],
            ]],
        ],
    ]);
    $this->exportPriceDocuments = function (string $name): array {
        $offer = $this->sellingPriceOffer;
        $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
        $response = $this->get(route('offers.download-word', $offer))->assertOk();
        $word = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        expect($zip->open($word))->toBeTrue();
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($dir = getenv('OFFER_PRICE_PREVIEW_DIR')) {
            file_put_contents($dir.'/'.$name.'.pdf', $pdf);
            copy($word, $dir.'/'.$name.'.docx');
        }

        return [(new Parser)->parseContent($pdf)->getText(), $xml];
    };
});

test('PDF and Word disclose selling unit rates instead of base costs without changing stored prices', function () {
    $original = $this->sellingPriceOffer->price_sections;
    [$pdf, $xml] = ($this->exportPriceDocuments)('selling-prices');
    foreach ([$pdf, $xml] as $document) {
        expect($document)->toContain('12 000,00', '4 500,00', '4 800,00', '119,988', '359,96', '22 559,96')
            ->not->toContain('10 000,00', '3 750,00', '4 000,00', '99,99');
    }
    expect($this->sellingPriceOffer->fresh()->price_sections)->toBe($original);
    $dom = new DOMDocument;
    $dom->loadXML($xml);
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $tables = $xpath->query('//w:tbl[w:tr[1]/w:tc/w:p/w:r/w:t="Cena jedn. (zł)"]');
    expect($tables->length)->toBe(2);
    foreach ($tables as $table) {
        foreach ($xpath->query('w:tr[position()>1]', $table) as $row) {
            $values = [];
            foreach ($xpath->query('w:tc', $row) as $cell) {
                $values[] = $cell->textContent;
            }
            expect(count($values))->toBe(6);
            $number = fn ($value) => (float) str_replace([' ', ','], ['', '.'], $value);
            expect(round($number($values[2]) * $number($values[4]), 2))->toBe($number($values[5]));
        }
    }
});

test('hiding unit prices hides selling rates and line values in both formats while retaining the final offer total', function () {
    $this->sellingPriceOffer->update(['show_unit_prices' => false]);
    [$pdf, $xml] = ($this->exportPriceDocuments)('hidden-prices');
    foreach ([$pdf, $xml] as $document) {
        expect($document)->toContain('22 559,96')->not->toContain('Cena jedn.', '12 000,00', '4 500,00', '4 800,00', '119,988', '10 000,00');
    }
});

test('section only PDF uses agreed section values and the request override does not persist price visibility', function () {
    $offer = $this->sellingPriceOffer;
    $pdf = (new Parser)->parseContent($this->get(route('offers.pdf', ['offer' => $offer, 'sections_only' => true]))->assertOk()->getContent())->getText();
    expect($pdf)->toContain('21 000,00', '1 559,96', '22 559,96')->not->toContain('Cena jedn.', '10 000,00');
    $pdf = (new Parser)->parseContent($this->get(route('offers.pdf', ['offer' => $offer, 'unit' => 0]))->assertOk()->getContent())->getText();
    expect($pdf)->not->toContain('Cena jedn.', '12 000,00', '119,988');
    expect($offer->fresh()->show_unit_prices)->toBeTrue();
});
