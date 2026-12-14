<?php

use App\Models\Company;
use App\Models\Offer;
use App\Models\User;
use App\Services\OfferContentService;
use Smalot\PdfParser\Parser;

test('only the owner can opt in to their profile signature and offer exports respect the choice', function () {
    $signer = User::factory()->create(['name' => 'Jan Podpisujący', 'job_title' => 'Dyrektor operacyjny']);
    $editor = User::factory()->create();
    $signer->assignRole('admin');
    $editor->assignRole('admin');
    $company = Company::create(['name' => 'Klient podpisu', 'company_type' => 'client']);
    $offer = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-SIGN', 'status' => 'w_toku']);
    $data = ['company_id' => $company->id, 'offer_number' => 'OF-SIGN', 'status' => 'w_toku', 'liczba_wyjazdow' => 1, 'liczba_noc' => 0, 'liczba_osob' => 1, 'stawka_noc' => 0];

    $this->actingAs($signer)->get(route('offers.edit', $offer))->assertOk()->assertDontSee('name="use_signature"', false);
    $this->put(route('offers.update', $offer), $data + ['use_signature' => '1'])->assertSessionHasErrors('use_signature');
    $image = imagecreatetruecolor(500, 140);
    $white = imagecolorallocate($image, 255, 255, 255);
    imagefill($image, 0, 0, $white);
    imagestring($image, 5, 80, 52, 'J. Podpisujacy', imagecolorallocate($image, 30, 45, 130));
    ob_start();
    imagepng($image);
    $signer->update(['signature_data' => base64_encode(ob_get_clean()), 'signature_mime' => 'image/png']);

    $this->get(route('offers.edit', $offer))->assertOk()->assertSee('name="use_signature" value="1"', false);
    $this->put(route('offers.update', $offer), $data + ['use_signature' => '1'])->assertSessionHasNoErrors();
    expect($offer->fresh()->signature_user_id)->toBe($signer->id);
    $this->actingAs($editor)->put(route('offers.update', $offer), $data + ['use_signature' => '0'])->assertSessionHasNoErrors();
    expect($offer->fresh()->signature_user_id)->toBe($signer->id);

    $html = view('offers.pdf', ['offer' => $offer->fresh(), 'signature' => app(OfferContentService::class)->signatureFor($offer->fresh()), 'companySettings' => null, 'logoBase64' => null])->render();
    $signatureBlock = substr($html, strpos($html, '<td class="sign-cell">'));
    expect(strpos($signatureBlock, $signer->name))->toBeLessThan(strpos($signatureBlock, $signer->job_title));
    expect(strpos($signatureBlock, $signer->job_title))->toBeLessThan(strpos($signatureBlock, 'alt="Podpis"'));
    expect(strpos($signatureBlock, 'alt="Podpis"'))->toBeLessThan(strpos($signatureBlock, 'Podpis i pieczęć'));

    $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
    $signed = (new Parser)->parseContent($pdf);
    expect($signed->getText())->toContain($signer->name);
    $word = $this->get(route('offers.download-word', $offer))->assertOk()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($word))->toBeTrue();
    expect($zip->getFromName('word/document.xml'))->toContain($signer->name, '<v:imagedata');
    $xml = $zip->getFromName('word/document.xml');
    $signerStart = strrpos($xml, $signer->name);
    $titleStart = strpos($xml, $signer->job_title, $signerStart);
    $imageStart = strpos($xml, '<v:imagedata', $signerStart);
    expect($signerStart)->toBeLessThan($titleStart);
    expect($titleStart)->toBeLessThan($imageStart);
    expect($imageStart)->toBeLessThan(strpos($xml, 'Podpis i pieczęć', $signerStart));
    $zip->close();
    if ($dir = getenv('OFFER_SIGNATURE_PREVIEW_DIR')) {
        file_put_contents($dir.'/signature.pdf', $pdf);
        copy($word, $dir.'/signature.docx');
    }

    $this->post(route('offers.clone', $offer), ['mode' => 'offer'])->assertRedirect();
    expect(Offer::latest('id')->first()->signature_user_id)->toBeNull();
    $this->actingAs($signer)->put(route('offers.update', $offer), $data + ['use_signature' => '0'])->assertSessionHasNoErrors();
    expect($offer->fresh()->signature_user_id)->toBeNull();
    $unsigned = (new Parser)->parseContent($this->get(route('offers.pdf', $offer))->assertOk()->getContent());
    expect($unsigned->getText())->not->toContain($signer->name);
    expect(count($signed->getObjectsByType('XObject', 'Image')))->toBeGreaterThan(count($unsigned->getObjectsByType('XObject', 'Image')));
});

test('job title is enabled by default appears in PDF and Word and can be disabled independently from the signature', function () {
    $user = User::factory()->create(['name' => 'Jan Opiekun', 'job_title' => 'Kierownik projektu']);
    $user->assignRole('admin');
    $company = Company::create(['name' => 'Klient stanowiska', 'company_type' => 'client']);
    $offer = Offer::create(['company_id' => $company->id, 'offer_number' => 'OF-JOB', 'assigned_user_id' => $user->id, 'status' => 'w_toku'])->fresh();
    $this->actingAs($user);
    expect($offer->show_job_title)->toBeTrue();
    $this->get(route('offers.edit', $offer))->assertOk()->assertSee('Dodaj stanowisko jako podpis na ofercie');
    $pdf = $this->get(route('offers.pdf', $offer))->assertOk()->getContent();
    expect((new Parser)->parseContent($pdf)->getText())->toContain('Kierownik projektu', 'Jan Opiekun');
    $word = $this->get(route('offers.download-word', $offer))->assertOk()->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($word))->toBeTrue();
    expect($zip->getFromName('word/document.xml'))->toContain('Kierownik projektu', 'Jan Opiekun');
    $zip->close();
    $data = ['company_id' => $company->id, 'offer_number' => 'OF-JOB', 'status' => 'w_toku', 'assigned_user_id' => $user->id, 'liczba_wyjazdow' => 1, 'liczba_noc' => 0, 'liczba_osob' => 1, 'stawka_noc' => 0, 'show_job_title' => '0'];
    $this->put(route('offers.update', $offer), $data)->assertSessionHasNoErrors();
    expect($offer->fresh()->show_job_title)->toBeFalse();
    expect((new Parser)->parseContent($this->get(route('offers.pdf', $offer))->assertOk()->getContent())->getText())->not->toContain('Kierownik projektu');
    $word = $this->get(route('offers.download-word', $offer))->assertOk()->baseResponse->getFile()->getPathname();
    $zip->open($word);
    expect($zip->getFromName('word/document.xml'))->not->toContain('Kierownik projektu');
    $zip->close();
    unset($data['show_job_title']);
    $this->put(route('offers.update', $offer), $data)->assertSessionHasNoErrors();
    expect($offer->fresh()->show_job_title)->toBeFalse();
    $this->put(route('offers.update', $offer), array_merge($data, ['show_job_title' => '1']))->assertSessionHasNoErrors();
    expect(app(OfferContentService::class)->jobTitleFor($offer->fresh()))->toBe('Kierownik projektu');
});

test('job title follows the selected signer rather than the exporting user and empty titles stay absent', function () {
    $signer = User::factory()->create(['job_title' => 'Główny inżynier']);
    $assignee = User::factory()->create(['job_title' => 'Opiekun klienta']);
    $offer = new Offer(['assigned_user_id' => $assignee->id, 'signature_user_id' => $signer->id]);
    $content = app(OfferContentService::class);
    expect($content->jobTitleFor($offer))->toBe('Główny inżynier');
    $offer->show_job_title = false;
    expect($content->jobTitleFor($offer))->toBeNull();
    $offer->show_job_title = true;
    $signer->update(['job_title' => null]);
    expect($content->jobTitleFor($offer->unsetRelation('signatureUser')))->toBeNull();
    $offer->signature_user_id = null;
    expect($content->jobTitleFor($offer->unsetRelation('signatureUser')))->toBe('Opiekun klienta');
});
