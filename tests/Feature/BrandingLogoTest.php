<?php

use App\Models\CompanySettings;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

test('stored logo stays on the current origin when the application has a different canonical domain', function () {
    $settings = CompanySettings::create([
        'name' => 'PRINŻ test',
        'welcome_page_mode' => 'general',
        'logo_data' => base64_encode('test-logo-binary'),
        'logo_mime' => 'image/png',
    ]);
    URL::forceRootUrl('https://app.example.test');
    URL::forceScheme('https');

    try {
        $logoUrl = $settings->logoUrl();
        expect($logoUrl)->toStartWith('/branding/logo?v=')->not->toContain('app.example.test');
        $this->get('https://alternate.example.test/')
            ->assertOk()->assertSee('src="'.$logoUrl.'"', false);
        $this->get('https://alternate.example.test'.$logoUrl)
            ->assertOk()->assertContent('test-logo-binary')->assertHeader('Content-Type', 'image/png');
    } finally {
        URL::forceRootUrl(null);
        URL::forceScheme(null);
    }
});

test('disabling client zone updates the active settings record and removes navigation even for superadmin', function () {
    Role::findOrCreate('superadmin');
    $user = User::factory()->create();
    $user->assignRole('superadmin');
    $settings = new CompanySettings([
        'name' => 'Firma', 'primary_color' => '#123456', 'welcome_page_mode' => 'general',
        'enabled_modules' => ['dashboard', 'client_zone', 'cylinders'],
    ]);
    $settings->id = 7;
    $settings->save();
    $this->actingAs($user)->get(route('cylinders.index'))
        ->assertOk()->assertSee('href="'.url('/client-zone').'"', false);
    $this->post(route('settings.company.update'), [
        'name' => 'Firma', 'primary_color' => '#123456', 'welcome_page_mode' => 'general',
        'enabled_modules' => ['dashboard', 'cylinders'],
    ])->assertSessionHasNoErrors()->assertRedirect(route('settings.company'));
    expect(CompanySettings::count())->toBe(1)
        ->and($settings->fresh()->moduleEnabled('client_zone'))->toBeFalse();
    $this->get(route('settings.company'))->assertOk()->assertDontSee('href="'.url('/client-zone').'"', false);
    $this->get(route('cylinders.index'))->assertOk()->assertDontSee('href="'.url('/client-zone').'"', false);
    $this->get(route('client-zone.index'))->assertForbidden();
    $this->post(route('settings.company.update'), [
        'name' => 'Firma', 'primary_color' => '#123456', 'welcome_page_mode' => 'general',
        'enabled_modules' => ['dashboard', 'client_zone', 'cylinders'],
    ])->assertSessionHasNoErrors();
    $this->get(route('cylinders.index'))->assertOk()->assertSee('href="'.url('/client-zone').'"', false);
});

test('uploaded application logo is persisted in database and served publicly', function () {
    Role::findOrCreate('superadmin');
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');

    $logo = UploadedFile::fake()->image('brand.png', 120, 60);

    $this->actingAs($superadmin)
        ->post(route('settings.company.update'), [
            'name' => 'Przykładowa firma',
            'primary_color' => '#123456',
            'welcome_page_mode' => 'general',
            'enabled_modules' => ['dashboard'],
            'logo' => $logo,
        ])
        ->assertRedirect(route('settings.company'));

    $settings = CompanySettings::firstOrFail();

    expect($settings->logo_data)->not->toBeNull()
        ->and($settings->logo_mime)->toBe('image/png')
        ->and($settings->logoUrl())->toContain('/branding/logo');

    $this->get(route('branding.logo'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});

test('saving settings without a new logo keeps the persisted logo', function () {
    Role::findOrCreate('superadmin');
    $superadmin = User::factory()->create();
    $superadmin->assignRole('superadmin');
    $settings = CompanySettings::create([
        'name' => 'Firma',
        'primary_color' => '#123456',
        'welcome_page_mode' => 'general',
        'logo_data' => base64_encode('existing-logo'),
        'logo_mime' => 'image/png',
    ]);

    $this->actingAs($superadmin)
        ->post(route('settings.company.update'), [
            'name' => 'Firma po zmianie',
            'primary_color' => '#654321',
            'welcome_page_mode' => 'general',
            'enabled_modules' => ['dashboard'],
        ])
        ->assertRedirect(route('settings.company'));

    expect($settings->refresh()->logo_data)->toBe(base64_encode('existing-logo'));
});

test('offer documents can embed the logo saved in company settings', function () {
    $settings = CompanySettings::create([
        'name' => 'Firma z własnym logo',
        'logo_data' => base64_encode('custom-logo-binary'),
        'logo_mime' => 'image/webp',
    ]);

    expect($settings->logoDataUri())
        ->toBe('data:image/webp;base64,'.base64_encode('custom-logo-binary'));
});

test('company can configure a separate tagline for offer documents', function () {
    $settings = CompanySettings::create([
        'name' => 'Firma z własnym hasłem',
        'offer_tagline' => "Pierwsza linia\nDruga linia",
    ]);

    expect($settings->offerTagline())->toBe("Pierwsza linia\nDruga linia");
});

test('superadmin configures and clears the optional logo background without changing the brand color', function () {
    $user = User::factory()->create()->assignRole(Role::findOrCreate('superadmin'));
    $settings = CompanySettings::create(['name' => 'KMR', 'primary_color' => '#123456']);
    $payload = ['name' => 'KMR', 'primary_color' => '#123456', 'welcome_page_mode' => 'general', 'enabled_modules' => ['dashboard']];
    $this->actingAs($user)->post(route('settings.company.update'), $payload + [
        'logo_background_enabled' => '1', 'logo_background_color' => '#1e293b',
    ])->assertSessionHasNoErrors();
    expect($settings->fresh()->logoBackgroundColor())->toBe('#1E293B')
        ->and($settings->fresh()->primaryColor())->toBe('#123456');
    $this->post(route('settings.company.update'), $payload)->assertSessionHasNoErrors();
    expect($settings->fresh()->logoBackgroundColor())->toBe('#1E293B');
    $this->post(route('settings.company.update'), $payload + [
        'logo_background_enabled' => '1', 'logo_background_color' => 'red;position:fixed',
    ])->assertSessionHasErrors('logo_background_color');
    expect($settings->fresh()->logoBackgroundColor())->toBe('#1E293B');
    $this->post(route('settings.company.update'), $payload + [
        'logo_background_enabled' => '0', 'logo_background_color' => '#1e293b',
    ])->assertSessionHasNoErrors();
    expect($settings->fresh()->logoBackgroundColor())->toBeNull();
});

test('configured logo background is shared by login favicons and public link previews and can be disabled', function () {
    $settings = CompanySettings::create(['name' => 'KMR', 'welcome_page_mode' => 'general', 'logo_background_color' => '#1E293B']);
    foreach (['login', 'home'] as $route) {
        $this->get(route($route))->assertOk()->assertSee('property="og:image"', false)
            ->assertSee(route('pwa.icon', ['size' => 512, 'v' => $settings->brandingVersion()]), false)
            ->assertSee('sizes="32x32"', false);
    }
    $this->get(route('login'))->assertSee('class="login-logo-frame"', false)->assertSee('--logo-background:#1E293B', false);
    $version = $settings->brandingVersion();
    $settings->update(['logo_background_color' => null]);
    expect($settings->brandingVersion())->not->toBe($version);
    $this->get(route('login'))->assertOk()->assertDontSee('class="login-logo-frame"', false)->assertDontSee('property="og:image"', false);
    $settings->forceFill(['logo_background_color' => 'invalid'])->save();
    expect($settings->logoBackgroundColor())->toBeNull();
});

test('transparent white logos stay visible on configured icon backgrounds at every supported size', function () {
    $logo = imagecreatetruecolor(40, 20);
    imagealphablending($logo, false);
    imagesavealpha($logo, true);
    imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
    imagefilledrectangle($logo, 10, 5, 29, 14, imagecolorallocatealpha($logo, 255, 255, 255, 0));
    ob_start();
    imagepng($logo);
    $png = (string) ob_get_clean();
    imagedestroy($logo);
    $settings = CompanySettings::create(['name' => 'KMR', 'logo_data' => base64_encode($png), 'logo_mime' => 'image/png', 'logo_background_color' => '#1E293B']);
    foreach ([32, 180, 192, 512] as $size) {
        $response = $this->get(route('pwa.icon', ['size' => $size]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $image = imagecreatefromstring($response->getContent());
        expect(imagesx($image))->toBe($size)->and(imagesy($image))->toBe($size)
            ->and(imagecolorat($image, 0, 0))->toBe(0x1E293B)
            ->and(imagecolorat($image, (int) ($size / 2), (int) ($size / 2)))->toBe(0xFFFFFF);
        imagedestroy($image);
    }
    $settings->update(['logo_background_color' => null]);
    $image = imagecreatefromstring($this->get(route('pwa.icon', ['size' => 192]))->getContent());
    expect(imagecolorat($image, 0, 0))->toBe(0xFFFFFF);
    imagedestroy($image);
});
