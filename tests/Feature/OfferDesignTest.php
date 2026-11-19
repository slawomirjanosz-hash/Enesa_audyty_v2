<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\User;
use App\Support\OfferDesign;
use Smalot\PdfParser\Parser;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('company design defaults to classic and only new offers follow a changed setting', function () {
    $user = User::factory()->create();
    $user->assignRole('superadmin');
    $company = Company::create(['name' => 'Klient', 'company_type' => 'client']);
    $settings = CompanySettings::create(['name' => 'Firma', 'primary_color' => '#204060', 'welcome_page_mode' => 'general']);
    $original = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-OLD', 'status' => 'w_toku']);
    expect($original->fresh()->designStyle())->toBe('classic');
    $page = $this->actingAs($user)->get(route('settings.company'))->assertOk()->assertSee('Wygląd ofert');
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//input[@name="offer_design_style"]')->length)->toBe(5);
    expect($xpath->evaluate('string(//input[@name="offer_design_style"][@checked]/@value)'))->toBe('classic');
    if ($dir = getenv('OFFER_DESIGN_PREVIEW_DIR')) {
        file_put_contents($dir.'/settings.html', $page->getContent());
    }
    $values = ['name' => 'Firma', 'primary_color' => '#204060', 'welcome_page_mode' => 'general', 'enabled_modules' => CompanySettings::defaultModules()];
    $this->post(route('settings.company.update'), $values + ['offer_design_style' => 'modern'])->assertSessionHasNoErrors()->assertRedirect();
    expect($settings->fresh()->offer_design_style)->toBe('modern');
    $new = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-NEW', 'status' => 'w_toku']);
    expect($new->designStyle())->toBe('modern')->and($original->fresh()->designStyle())->toBe('classic');
    $settings->update(['offer_design_style' => 'technical']);
    $new->update(['offer_title' => 'Aktualizacja']);
    expect($new->fresh()->designStyle())->toBe('modern');
    $this->post(route('offers.clone', $new), ['mode' => 'offer'])->assertRedirect();
    expect(Offer::latest('id')->first()->designStyle())->toBe('technical');
    $this->post(route('settings.company.update'), $values + ['offer_design_style' => '../unknown'])->assertSessionHasErrors('offer_design_style');
    $this->post(route('settings.company.update'), $values)->assertSessionHasNoErrors();
    expect($settings->fresh()->offer_design_style)->toBe('technical');
});

test('all five designs export real PDFs and Word documents and preview never saves an offer', function () {
    $user = User::factory()->create();
    $user->assignRole('superadmin');
    $this->actingAs($user);
    $settings = CompanySettings::create(['name' => 'Firma techniczna Sp. z o.o.', 'primary_color' => '#204060', 'email' => 'biuro@example.test', 'address' => 'ul. Przemysłowa 12', 'city' => 'Cieszyn', 'nip' => '1234567890']);
    $company = Company::create(['name' => 'Zakład produkcyjny Sp. z o.o.', 'company_type' => 'client', 'address' => 'ul. Zakładowa 5', 'city' => 'Warszawa']);
    $texts = [
        ['name' => 'Przedmiot oferty', 'content' => '<p>Analiza zużycia energii i poprawa efektywności instalacji. Zachowujemy polskie znaki: ąęłńóśźż.</p>', 'placement' => 'before_price'],
        ['name' => 'Zakres prac', 'content' => '<ul><li>Przegląd dokumentacji i pomiary</li><li>Opracowanie wariantów modernizacji</li></ul>', 'placement' => 'before_price'],
        ['name' => 'Warunki realizacji', 'content' => '<p>Realizacja w ciągu 30 dni od uzgodnienia zakresu. Płatność: 14 dni od daty faktury.</p>', 'placement' => 'after_price'],
    ];
    foreach (OfferDesign::STYLES as $key => $design) {
        $settings->update(['offer_design_style' => $key]);
        $offer = Offer::create([
            'company_id' => $company->id, 'offer_number' => 'OF-STYLE-'.$key, 'status' => 'w_toku',
            'offer_title' => 'Modernizacja instalacji i poprawa efektywności energetycznej', 'show_unit_prices' => true,
            'show_total' => true, 'text_sections' => $texts,
            'price_sections' => [['name' => 'Zakres podstawowy', 'rows' => [
                ['opis' => 'Pomiary i analiza techniczna', 'ilosc' => 1, 'jedn' => 'kpl.', 'cena_jedn' => 12500, 'z_narzutem' => 12500],
                ['opis' => 'Raport i warianty modernizacji', 'ilosc' => 2, 'jedn' => 'szt.', 'cena_jedn' => 2500, 'z_narzutem' => 5000],
            ]]],
        ]);
        $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
        $text = (new Parser)->parseContent($pdf)->getText();
        expect($text)->toContain('17 500,00', 'Zakład produkcyjny', 'Warunki realizacji', 'ąęłńóśźż');
        $response = $this->get(route('offers.download-word', $offer))->assertOk();
        $word = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        expect($zip->open($word))->toBeTrue();
        $xml = $zip->getFromName('word/document.xml');
        $styles = $zip->getFromName('word/styles.xml');
        $zip->close();
        $dom = new DOMDocument;
        expect($dom->loadXML($xml))->toBeTrue();
        expect($styles)->toContain($design['word_font']);
        expect($xml)->toContain('17 500,00', 'ąęłńóśźż');
        if ($dir = getenv('OFFER_DESIGN_PREVIEW_DIR')) {
            file_put_contents($dir.'/'.$key.'.pdf', $pdf);
            copy($word, $dir.'/'.$key.'.docx');
        }
        $count = Offer::count();
        $this->get(route('settings.company.offer-preview', ['style' => $key]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect(Offer::count())->toBe($count);

        $offer->update(['show_unit_prices' => false, 'show_total' => false]);
        $withoutPrices = (new Parser)->parseContent($this->get(route('offers.pdf', ['offer' => $offer, 'sections_only' => 1]))->assertOk()->getContent())->getText();
        expect($withoutPrices)->not->toContain('17 500,00', '12 500,00', 'Łącznie netto');
    }

    $this->get(route('settings.company.offer-preview', ['style' => 'unknown']))->assertSessionHasErrors('style');
    $staff = User::factory()->create(['individual_permissions' => true]);
    $staff->assignRole(Role::findOrCreate('auditor'));
    $staff->givePermissionTo(Permission::findOrCreate('offers.view'));
    $this->actingAs($staff)->get(route('settings.company.offer-preview', ['style' => 'modern']))->assertForbidden();
});

test('all offer designs paginate long price lists without losing content', function () {
    $user = User::factory()->create();
    $user->assignRole('superadmin');
    $this->actingAs($user);
    $settings = CompanySettings::create(['name' => 'Firma']);
    $company = Company::create(['name' => 'Klient', 'company_type' => 'client']);
    $rows = array_map(fn ($i) => ['opis' => 'Pozycja techniczna '.$i, 'ilosc' => 1, 'jedn' => 'szt.', 'cena_jedn' => 100, 'z_narzutem' => 100], range(1, 55));
    foreach (array_keys(OfferDesign::STYLES) as $key) {
        $settings->update(['offer_design_style' => $key]);
        $offer = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-LONG-'.$key, 'status' => 'w_toku', 'show_total' => true, 'show_unit_prices' => true, 'price_sections' => [['name' => 'Wariant', 'rows' => $rows]]]);
        $parsed = (new Parser)->parseContent($this->get(route('offers.pdf', $offer))->assertOk()->getContent());
        expect(count($parsed->getPages()))->toBeGreaterThan(1);
        expect($parsed->getText())->toContain('Pozycja techniczna 1', 'Pozycja techniczna 55', '5 500,00');
    }
});
