<?php

use App\Models\InternalApplication;
use App\Models\User;
use App\Services\HeatRecoveryExternalData;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

function heatWeatherFixture(int $year, bool $boundary): array
{
    $start = $boundary ? CarbonImmutable::create($year - 1, 12, 31, 0, 0, 0, 'UTC') : CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'UTC');
    $end = $boundary ? $start->addDay() : $start->addYear();
    $t = $h = [];
    for ($date = $start; $date->lt($end); $date = $date->addHour()) {
        $t[$date->format('YmdH')] = 5.2;
        $h[$date->format('YmdH')] = 70;
    }

    return ['properties' => ['parameter' => ['T2M' => $t, 'RH2M' => $h]]];
}

test('annual data endpoints require explicit application access including client boundary', function () {
    $app = InternalApplication::create(['name' => 'Heat', 'original_filename' => 'heat.html', 'html_content' => '<h1>Heat</h1>', 'size' => 13]);
    foreach (['auditor', 'client_user'] as $name) {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate($name));
        if ($name === 'client_user') {
            $user->givePermissionTo('internal_applications.view');
        }
        $this->actingAs($user)->getJson(route('internal-applications.data.weather', [$app, 'latitude' => 50, 'longitude' => 20, 'year' => 2025]))->assertForbidden();
        $this->getJson(route('internal-applications.data.price', $app))->assertForbidden();
    }
});

test('weather API validates input returns complete Polish calendar and caches upstream requests', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29'));
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('admin'));
    $app = InternalApplication::create(['name' => 'Heat', 'original_filename' => 'heat.html', 'html_content' => 'Heat', 'size' => 4]);
    $this->actingAs($user);
    $url = route('internal-applications.data.weather', $app);
    $this->getJson($url.'?latitude=500&longitude=20&year=2025')->assertUnprocessable();
    $this->getJson($url.'?latitude=50&longitude=20&year=2026')->assertUnprocessable();
    Http::fake(fn ($request) => Http::response(heatWeatherFixture(2025, $request['start'] === '20241231')));
    $response = $this->getJson($url.'?latitude=50&longitude=20&year=2025')->assertOk()->assertJsonCount(8760, 'hours');
    expect($response->json('hours.0.0'))->toBe(CarbonImmutable::parse('2025-01-01', 'Europe/Warsaw')->timestamp);
    $this->getJson($url.'?latitude=50&longitude=20&year=2025')->assertOk();
    Http::assertSentCount(2);
});

test('weather normalization handles leap year DST and rejects incomplete or missing weather', function () {
    $service = new HeatRecoveryExternalData;
    $datasets = [heatWeatherFixture(2024, true), heatWeatherFixture(2024, false)];
    $result = $service->normalizeWeather($datasets, 49.3, 19.9, 2024);
    expect($result['hours'])->toHaveCount(8784);
    unset($datasets[1]['properties']['parameter']['T2M']['2024033101']);
    expect(fn () => $service->normalizeWeather($datasets, 49.3, 19.9, 2024))->toThrow(RuntimeException::class);
    $datasets = [heatWeatherFixture(2025, true), heatWeatherFixture(2025, false)];
    $datasets[1]['properties']['parameter']['T2M']['2025020100'] = -999;
    expect(fn () => $service->normalizeWeather($datasets, 50, 20, 2025))->toThrow(RuntimeException::class);
});

test('TGE monthly fallback parses only PMEF_F price and discloses date source and stale state', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29'));
    Cache::forget('heat-certificate-quote-v1');
    Cache::forget('heat-certificate-last-v1');
    Http::fake([
        'https://tge.pl/prawa-majatkowe-rpm' => Http::response('<input value="2026-12-24"><table><tr><td>TGEeff</td><td>-</td></tr></table>'),
        'https://tge.pl/dane-statystyczne' => Http::response('<a href="/aktualnosci-dane-statystyczne-czytaj?cmn_id=1">Raport</a>'),
        'https://tge.pl/aktualnosci-dane-statystyczne-czytaj*' => Http::response('<h1>Podsumowanie działalności TGE w listopadzie 2026 r.</h1><p>PMOZE_A 24,74 zł/MWh.</p><p>Średnia ważona cena sesyjna instrumentu PMEF_F wyniosła 2 422,48 zł/toe, wzrost o 87,86 zł/toe.</p>'),
    ]);
    $service = new HeatRecoveryExternalData;
    $quote = $service->price();
    expect($quote['price'])->toBe(2422.48)->and($quote['date'])->toBe('2026-11-30')->and($quote['kind'])->toBe('monthly')->and($quote['stale'])->toBeFalse();
    Cache::forget('heat-certificate-quote-v1');
    Http::swap(new Factory);
    Http::fake(fn () => Http::response('unavailable', 503));
    $quote = $service->price();
    expect($quote['stale'])->toBeTrue()->and($quote['price'])->toBe(2422.48);
});

test('session prices require an actual recent date and correct index instead of min max or other certificate', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-29'));
    $service = new HeatRecoveryExternalData;
    expect($service->parseSession('<input value="2026-12-24"><table><tr><td>TGEeff</td><td>2 440,01</td></tr></table>')['price'])->toBe(2440.01);
    expect($service->parseSession('<table><tr><td>TGEeff</td><td>2 440,01</td></tr></table>'))->toBeNull();
    expect($service->parseSession('<input value="2026-12-24"><table><tr><td>PMEF_F</td><td>2 400,00</td><td>2 500,00</td></tr></table>'))->toBeNull();
    expect($service->parseMonthly('<h1>Podsumowanie działalności TGE w listopadzie 2026 r.</h1><p>Opłata zastępcza 2326,99 zł/toe</p>', 'https://tge.pl/example'))->toBeNull();
});
