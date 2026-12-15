<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\User;
use Smalot\PdfParser\Parser;

beforeEach(function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $this->actingAs($user);
    CompanySettings::create(['name' => 'Firma testowa', 'primary_color' => '#204060']);
    $company = Company::create(['name' => 'Klient testowy', 'company_type' => 'client']);
    $this->paginationOffer = Offer::create([
        'company_id' => $company->id, 'offer_number' => 'OF-PAGINATION', 'status' => 'w_toku',
        'offer_title' => 'Oferta testowa - podział sekcji', 'show_unit_prices' => true, 'show_total' => true,
    ]);
    $this->fillerSection = [
        'name' => 'Wprowadzenie', 'placement' => 'before_price',
        'content' => '<p>'.implode('<br>', array_map(fn ($i) => 'Wiersz wprowadzenia '.$i, range(1, 23))).'<br>KONIEC_WPROWADZENIA</p>',
    ];
    $this->renderPaginationPdf = function (string $name): array {
        $pdf = $this->get(route('offers.pdf', $this->paginationOffer))->assertOk()->getContent();
        $this->paginationPdf = $pdf;
        if ($dir = getenv('OFFER_PAGINATION_PREVIEW_DIR')) {
            file_put_contents($dir.'/'.$name.'.pdf', $pdf);
        }

        return array_map(fn ($page) => $page->getText(), (new Parser)->parseContent($pdf)->getPages());
    };
});

test('short offer sections move intact with paragraphs lists or tables before and after pricing', function ($kind, $placement) {
    $lines = array_map(fn ($i) => 'WIERSZ_SEKCJI_'.$i.' - opis prac i uzgodnionego zakresu.', range(1, 14));
    $content = match ($kind) {
        'paragraphs' => implode('', array_map(fn ($line) => '<p>'.$line.'</p>', $lines)),
        'list' => '<ul><li>'.implode('</li><li>', $lines).'</li></ul>',
        'table' => '<table><thead><tr><th>Lp.</th><th>Lokalizacja</th></tr></thead><tbody>'.implode('', array_map(fn ($line) => '<tr><td>1</td><td>'.$line.'</td></tr>', $lines)).'</tbody></table>',
    };
    $this->paginationOffer->update([
        'text_sections' => [$this->fillerSection, ['name' => 'Lokalizacje objęte audytem', 'content' => $content, 'placement' => $placement]],
        'price_sections' => $placement === 'after_price' ? [['name' => 'Usługa', 'rows' => [['opis' => 'Audyt', 'ilosc' => 1, 'jedn' => 'szt', 'cena_jedn' => 100, 'z_narzutem' => 100]]]] : [],
    ]);
    $pages = ($this->renderPaginationPdf)($kind.'-'.$placement);
    $headingPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'Lokalizacje objęte audytem')));
    $fillerPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'KONIEC_WPROWADZENIA')));
    expect($headingPage)->not->toBeNull()->toBeGreaterThan($fillerPage);
    expect($pages[$headingPage])->toContain('WIERSZ_SEKCJI_1 ', 'WIERSZ_SEKCJI_14 ');
    expect(count($pages))->toBe(2);
})->with(['paragraphs', 'list', 'table'])->with(['before_price', 'after_price']);

test('oversized offer sections flow naturally and keep the heading with the first content', function ($kind) {
    $lines = array_map(fn ($i) => 'DLUGI_WIERSZ_'.$i.' - zakres audytu energetycznego.', range(1, 90));
    $content = match ($kind) {
        'paragraphs' => '<p>'.implode('<br>', $lines).'</p>',
        'list' => '<ol><li>'.implode('</li><li>', $lines).'</li></ol>',
        'table' => '<table><tbody>'.implode('', array_map(fn ($line) => '<tr><td>'.$line.'</td></tr>', $lines)).'</tbody></table>',
    };
    $this->paginationOffer->update(['text_sections' => [$this->fillerSection, ['name' => 'Rozbudowany zakres prac', 'content' => $content]]]);
    $pages = ($this->renderPaginationPdf)('long-'.$kind);
    $headingPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'Rozbudowany zakres prac')));
    expect($pages[$headingPage])->toContain('DLUGI_WIERSZ_1 ');
    expect(implode("\n", $pages))->toContain('DLUGI_WIERSZ_90 ');
    foreach (range(1, 90) as $i) {
        expect(substr_count(implode("\n", $pages), 'DLUGI_WIERSZ_'.$i.' '))->toBe(1);
    }
    if ($kind === 'table') {
        foreach ((new Parser)->parseContent($this->paginationPdf)->getPages() as $page) {
            preg_match_all('/\/F\w+\s+([0-9.]+)\s+Tf/', $page->get('Contents')->getContent(), $fonts);
            expect(min(array_map('floatval', $fonts[1])))->toBeGreaterThanOrEqual(7.0);
        }
    }
    expect(count($pages))->toBeGreaterThan(2)->toBeLessThanOrEqual(5);
})->with(['paragraphs', 'list', 'table']);

test('a long section never leaves its heading alone near the page boundary', function ($lineCount, $intro) {
    $this->fillerSection['content'] = '<p>'.implode('<br>', array_fill(0, $lineCount, 'Wiersz wprowadzenia')).'</p>';
    $this->paginationOffer->update(['text_sections' => [
        $this->fillerSection,
        ['name' => 'Nagłówek przy granicy strony', 'content' => $intro.'<p>'.implode('<br>', array_map(fn ($i) => 'GRANICA_'.$i.' - pierwszy i kolejne wiersze treści.', range(1, 90))).'</p>'],
    ]]);
    $pages = ($this->renderPaginationPdf)('boundary-'.$lineCount.'-'.($intro === '' ? 'plain' : ($intro[1] === 'p' ? 'blank' : 'subheading')));
    $headingPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'Nagłówek przy granicy strony')));
    expect($pages[$headingPage])->toContain('GRANICA_1 ');
})->with([28, 29, 30, 31, 32])->with(['', '<p><br></p>', '<h3>Etap pierwszy</h3>']);

test('a photo only section keeps its title with the first photo even when all photos span pages', function () {
    $image = imagecreatetruecolor(600, 300);
    imagefill($image, 0, 0, imagecolorallocate($image, 45, 99, 120));
    ob_start();
    imagejpeg($image);
    $photo = 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
    imagedestroy($image);
    $this->paginationOffer->update(['text_sections' => [
        $this->fillerSection,
        ['name' => 'Zdjęcia instalacji', 'content' => '', 'photos' => array_fill(0, 4, $photo)],
    ]]);
    $pages = ($this->renderPaginationPdf)('photos');
    $headingPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'Zdjęcia instalacji')));
    expect($headingPage)->toBeGreaterThan(0);
    $page = (new Parser)->parseContent($this->paginationPdf)->getPages()[$headingPage];
    expect($page->get('Contents')->getContent())->toMatch('/\/I\d+\s+Do/');
});

test('long pricing tables keep the pricing title with the first row and retain the last row', function () {
    $this->paginationOffer->update([
        'text_sections' => [$this->fillerSection],
        'price_sections' => [['name' => 'Zakres podstawowy', 'rows' => array_map(fn ($i) => [
            'opis' => 'POZYCJA_'.$i.' - audyt', 'ilosc' => 1, 'jedn' => 'szt', 'cena_jedn' => 100, 'z_narzutem' => 100,
        ], range(1, 80))]],
    ]);
    $pages = ($this->renderPaginationPdf)('pricing');
    $headingPage = array_key_first(array_filter($pages, fn ($text) => str_contains($text, 'Wycena')));
    expect($pages[$headingPage])->toContain('POZYCJA_1 ');
    expect(implode("\n", $pages))->toContain('POZYCJA_80 ');
});
