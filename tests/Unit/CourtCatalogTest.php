<?php

use App\Modules\Orders\Services\CourtCatalog;
use Tests\TestCase;

uses(TestCase::class);

it('contains the complete sourced catalog without duplicate court names', function () {
    $data = json_decode(file_get_contents(resource_path('data/orders/court-catalog.json')), true, 512, JSON_THROW_ON_ERROR);
    expect(count($data['courts']))->toBe($data['metadata']['court_count'])->toBe(404);
    $names = array_column($data['courts'], 'value');
    expect(count(array_unique($names)))->toBe(count($names));
    $codes = array_count_values(array_column($data['courts'], 'code'));
    expect($codes['SA'])->toBe(11)->and($codes['SO'])->toBe(47)->and($codes['SR'])->toBe(319)->and($codes['WSA'])->toBe(16);
    foreach ($data['courts'] as $court) {
        expect($court['city'])->not->toBeEmpty()->and(mb_strlen($court['value']))->toBeLessThanOrEqual(255);
    }
});

it('ranks Gliwice then Silesia without adding irrelevant courts to a city search', function () {
    $catalog = new CourtCatalog;
    $initial = $catalog->search('court');
    expect(array_column(array_slice($initial['suggestions'], 0, 3), 'value'))->toBe(['Sąd Okręgowy w Gliwicach', 'Sąd Rejonowy w Gliwicach', 'Wojewódzki Sąd Administracyjny w Gliwicach']);
    $regional = $catalog->search('court', 'okregowy');
    expect($regional['suggestions'][0]['value'])->toBe('Sąd Okręgowy w Gliwicach');
    foreach (array_slice($regional['suggestions'], 1, 5) as $court) {
        expect($court['detail'])->toContain('Śląsk');
    }
    $warsaw = $catalog->search('court', 'Warszawa', 50);
    expect($warsaw['total'])->toBeGreaterThan(10);
    foreach ($warsaw['suggestions'] as $court) {
        expect($court['detail'])->toContain('Warszawa')->and($court['value'])->not->toContain('Gliwicach');
    }
});

it('understands Polish diacritics abbreviated types and combined name city queries', function () {
    $catalog = new CourtCatalog;
    expect($catalog->search('court', 'SO gliwice')['suggestions'][0]['value'])->toBe('Sąd Okręgowy w Gliwicach')
        ->and($catalog->search('court', 'sąd okręgowy gliwice')['total'])->toBe(1)
        ->and($catalog->search('court', 'SR Łódź')['total'])->toBeGreaterThan(0)
        ->and($catalog->search('court', 'sr lodz'))->toBe($catalog->search('court', 'SR Łódź'))
        ->and($catalog->search('court', 'SA Katowice')['total'])->toBe(1)
        ->and($catalog->search('court', 'Tarnowskie Góry')['total'])->toBe(1)
        ->and($catalog->search('court', 'niewystepujacy sad xyz')['suggestions'])->toBe([]);
});

it('suggests bankruptcy restructuring and other common proceedings without external requests', function () {
    $catalog = new CourtCatalog;
    expect($catalog->search('type', 'restrukturyzacja')['total'])->toBe(5)
        ->and(array_column($catalog->search('type', 'upadlosc')['suggestions'], 'value'))->toContain('Upadłość konsumencka', 'Postępowanie upadłościowe')
        ->and($catalog->search('type', 'egzekucja')['suggestions'][0]['value'])->toBe('Postępowanie egzekucyjne');
});
