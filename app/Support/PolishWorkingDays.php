<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class PolishWorkingDays
{
    public static function label(CarbonImmutable $date): ?string
    {
        // Statutory holidays; employer-specific days off are entered manually.
        $fixed = ['01-01', '01-06', '05-01', '05-03', '08-15', '11-01', '11-11', '12-25', '12-26'];
        if ($date->year >= 2025) {
            $fixed[] = '12-24';
        }
        $year = $date->year;
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $value = $h + $l - 7 * $m + 114;
        $easter = CarbonImmutable::create($year, intdiv($value, 31), $value % 31 + 1, 0, 0, 0, 'Europe/Warsaw');
        if (in_array($date->format('m-d'), $fixed, true) || in_array($date->toDateString(), [$easter->toDateString(), $easter->addDay()->toDateString(), $easter->addDays(49)->toDateString(), $easter->addDays(60)->toDateString()], true)) {
            return 'Święto';
        }

        return $date->isSaturday() ? 'Sobota' : ($date->isSunday() ? 'Niedziela' : null);
    }
}
