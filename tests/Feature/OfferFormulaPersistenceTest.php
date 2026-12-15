<?php

use App\Models\Company;
use App\Models\Offer;
use App\Models\User;
use Smalot\PdfParser\Parser;

test('offer row formulas survive saving reopening and editing independently of numeric values', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $company = Company::create(['name' => 'Klient formuł', 'company_type' => 'client']);
    $sections = [
        ['name' => 'Główna', 'rows' => [[
            'opis' => 'Pomiary', 'jedn' => 'szt', 'ilosc' => 5, 'cena_jedn' => 25, 'z_narzutem' => 125,
            'formulas' => ['ilosc' => '=2+3', 'cena_jedn' => '=100/4'],
        ]]],
        ['name' => 'Dodatkowa', 'rows' => [[
            'opis' => 'Analiza', 'jedn' => 'szt', 'ilosc' => 3, 'cena_jedn' => 50, 'z_narzutem' => 150,
            'formulas' => ['cena_jedn' => '=20+30'],
        ]]],
    ];
    $data = [
        'company_id' => $company->id, 'offer_number' => 'OF-FORMULA-KEEP', 'status' => 'w_toku',
        'show_unit_prices' => '1', 'show_total' => '1', 'delegations' => '[]',
        'liczba_wyjazdow' => 1, 'liczba_noc' => 0, 'liczba_osob' => 1, 'stawka_noc' => 0,
        'price_sections' => json_encode($sections),
    ];
    $this->actingAs($user)->post(route('offers.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $offer = Offer::where('offer_number', $data['offer_number'])->firstOrFail();
    expect($offer->price_sections)->toBe($sections);
    $this->get(route('offers.edit', $offer))->assertOk()->assertViewHas('editorPriceSections', $sections);

    $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
    $text = (new Parser)->parseContent($pdf)->getText();
    expect($text)->toContain('125,00', '150,00')->not->toContain('=2+3', '=100/4', '=20+30');

    // Replacing a formula with an ordinary number removes only that field's metadata.
    $sections[0]['rows'][0]['ilosc'] = 7;
    $sections[0]['rows'][0]['z_narzutem'] = 175;
    unset($sections[0]['rows'][0]['formulas']['ilosc']);
    $data['price_sections'] = json_encode($sections);
    $this->put(route('offers.update', $offer), $data)->assertSessionHasNoErrors()->assertRedirect();
    expect($offer->fresh()->price_sections)->toBe($sections);
    $this->get(route('offers.edit', $offer))->assertOk()->assertViewHas('editorPriceSections', $sections);
});
