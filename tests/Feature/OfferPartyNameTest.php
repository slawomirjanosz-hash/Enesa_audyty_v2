<?php

use App\Models\Company;
use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\User;
use App\Services\OfferContentService;

test('company legal forms remain together without joining other words', function () {
    $formatter = app(OfferContentService::class);
    foreach (['SP. Z O.O.', 'sp. z o. o.', 'spółka z o.o.', 'Sp z o.o'] as $form) {
        expect($formatter->partyName('CIEPŁOWNIA RYDUŁTOWY '.$form.' Oddział'))
            ->toBe('CIEPŁOWNIA RYDUŁTOWY '.str_replace(' ', "\u{00A0}", $form).' Oddział');
    }
    expect($formatter->partyName('Długa nazwa przedsiębiorstwa'))->toBe('Długa nazwa przedsiębiorstwa');
});

test('offer exports keep the recipient legal form together and preserve stored names', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $this->actingAs($user);
    CompanySettings::create(['name' => 'PRINŻ CIESZYN SP. Z O. O.', 'primary_color' => '#204060']);
    $name = 'CIEPŁOWNIA RYDUŁTOWY SP. Z O.O.';
    $company = Company::create(['name' => $name, 'company_type' => 'client', 'address' => '16 Lipca 14', 'postcode' => '41-506', 'city' => 'Chorzów']);
    $offer = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-WRAP', 'status' => 'w_toku', 'offer_title' => 'Oferta testowa']);
    $this->get(route('offers.edit', $offer))->assertOk()->assertSee('41-506 Chorzów')->assertSee('data-postcode="41-506"', false);
    expect(view('offers.pdf', ['offer' => $offer, 'companySettings' => CompanySettings::first(), 'logoBase64' => null])->render())->toContain('41-506 Chorzów');
    $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
    if ($dir = getenv('OFFER_PARTY_PREVIEW_DIR')) {
        file_put_contents($dir.'/party-name.pdf', $pdf);
    }
    $word = $this->get(route('offers.download-word', $offer))->assertOk();
    $zip = new ZipArchive;
    $zip->open($word->baseResponse->getFile()->getPathname());
    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    expect($xml)->toContain("CIEPŁOWNIA RYDUŁTOWY SP.\u{00A0}Z\u{00A0}O.O.", '41-506 Chorzów');
    expect($company->fresh()->name)->toBe($name);
});
