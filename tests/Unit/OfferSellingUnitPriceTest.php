<?php

use App\Services\OfferContentService;

test('printed unit prices include profit and reproduce the agreed line value after currency rounding', function ($quantity, $total, $expected) {
    $formatted = (new OfferContentService)->sellingUnitPrice(['ilosc' => $quantity, 'z_narzutem' => $total, 'cena_jedn' => 99999]);
    expect($formatted)->toBe($expected);
    $unit = (float) str_replace([' ', ','], ['', '.'], $formatted);
    expect(round($unit * $quantity, 2))->toBe(round($total, 2));
})->with([
    [1, 12000, '12 000,00'],
    [2, 9000, '4 500,00'],
    [0.25, 1200, '4 800,00'],
    [3, 359.964, '119,988'],
    [3, 10, '3,333'],
    [3, 0.036, '0,012'],
    [-2, -12, '6,00'],
    [2, -12, '-6,00'],
    [0, 0, '0,00'],
]);

test('invalid or zero quantities never fall back to exposing the base unit cost', function ($quantity) {
    expect((new OfferContentService)->sellingUnitPrice(['ilosc' => $quantity, 'cena_jedn' => 10000, 'z_narzutem' => 0]))->toBe('0,00');
})->with([0, INF, NAN]);
