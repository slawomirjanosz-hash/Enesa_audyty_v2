<?php

use App\Models\CompanySettings;
use App\Models\User;
use Spatie\Permission\Models\Role;

test('public install metadata follows each deployment brand without exposing company contact data', function () {
    $brand = CompanySettings::create(['name' => 'PRINŻ CIESZYN', 'short_name' => 'PRINZ', 'primary_color' => '#203D60', 'email' => 'private@example.test']);
    $manifest = $this->get(route('pwa.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJsonPath('name', 'PRINŻ CIESZYN')->assertJsonPath('short_name', 'PRINZ')
        ->assertJsonPath('theme_color', '#203D60')->assertJsonPath('display', 'standalone')
        ->assertJsonPath('scope', '/')->assertJsonPath('start_url', '/pwa/open')
        ->assertDontSee('private@example.test');
    foreach ($manifest->json('icons') as $icon) {
        $image = $this->get($icon['src'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $dimensions = getimagesizefromstring($image->getContent());
        expect($dimensions[0].'x'.$dimensions[1])->toBe($icon['sizes']);
    }
    $brand->update(['name' => 'TOEN', 'short_name' => 'TOEN', 'primary_color' => '#651919']);
    $this->get(route('pwa.manifest'))->assertJsonPath('name', 'TOEN')->assertJsonPath('theme_color', '#651919');
    $this->get(route('pwa.install'))->assertOk()->assertSee('TOEN na telefonie')->assertSee('Android')->assertSee('iPhone / iPad');
    $this->get('/pwa/icon/999.png')->assertNotFound();
});

test('install icons contain a padded company logo and tolerate a missing or invalid logo', function () {
    $logo = imagecreatetruecolor(400, 100);
    imagefill($logo, 0, 0, imagecolorallocate($logo, 200, 30, 40));
    ob_start();
    imagepng($logo);
    $png = (string) ob_get_clean();
    imagedestroy($logo);
    $brand = CompanySettings::create(['name' => 'ENESA', 'logo_data' => base64_encode($png), 'logo_mime' => 'image/png']);
    $response = $this->get(route('pwa.icon', ['size' => 512]))->assertOk();
    $image = imagecreatefromstring($response->getContent());
    expect(imagecolorat($image, 256, 256))->toBe(0xC81E28)
        ->and(imagecolorat($image, 0, 0))->toBe(0xFFFFFF);
    imagedestroy($image);
    $brand->update(['logo_data' => 'invalid']);
    $this->get(route('pwa.icon', ['size' => 180]))->assertOk()->assertHeader('Content-Type', 'image/png');
});

test('opening an installed app still requires login and preserves staff and client destinations', function () {
    $this->get(route('pwa.open'))->assertRedirect(route('login'));
    Role::findOrCreate('admin');
    Role::findOrCreate('client_user');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin)->get(route('pwa.open'))->assertRedirect(route(CompanySettings::staffLandingRoute()));
    $client = User::factory()->create();
    $client->assignRole('client_user');
    $this->actingAs($client)->get(route('pwa.open'))->assertRedirect(route('client.dashboard'));
});

test('login and staff shell expose installation using the same company metadata', function () {
    $this->get(route('login'))->assertOk()->assertSee('/app.webmanifest', false)->assertSee('Zainstaluj aplikację na telefonie')->assertSee('data-pwa-banner', false);
    foreach (['audit', 'general', 'login_only'] as $mode) {
        CompanySettings::updateOrCreate([], ['name' => 'PRINŻ', 'welcome_page_mode' => $mode]);
        $page = $this->followingRedirects()->get(route('home'))->assertOk()->assertSee('data-pwa-entry', false);
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        expect((new DOMXPath($dom))->query('//a[@data-pwa-entry and @href="/install" and not(@hidden)]')->length)->toBe(1);
    }
    $install = $this->get(route('pwa.install'))->assertOk()->assertSee('Jeśli nie pojawiło się okno instalacji');
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$install->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@data-pwa-install and not(@hidden)]')->length)->toBe(1);
    Role::findOrCreate('admin');
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $dashboard = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
        ->assertSee('/app.webmanifest', false)->assertSee('/css/mobile-app.css', false)->assertSee('Zainstaluj aplikację')->assertDontSee('data-pwa-banner', false);
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$dashboard->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@id="topbar"]//a[@data-pwa-entry]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="sidebar"]//a[@data-pwa-menu]')->length)->toBe(1);
});
