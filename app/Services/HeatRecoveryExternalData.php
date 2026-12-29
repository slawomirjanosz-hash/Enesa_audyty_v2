<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class HeatRecoveryExternalData
{
    public function weather(float $latitude, float $longitude, int $year): array
    {
        $latitude = round($latitude, 3);
        $longitude = round($longitude, 3);

        return Cache::remember('heat-weather-v1:'.$latitude.':'.$longitude.':'.$year, now()->addDays(30), function () use ($latitude, $longitude, $year): array {
            $parameters = ['parameters' => 'T2M,RH2M', 'community' => 'RE', 'latitude' => $latitude, 'longitude' => $longitude, 'format' => 'JSON', 'time-standard' => 'UTC'];
            $datasets = [];
            // Include the UTC hour belonging to January 1st in Poland. Filter
            // the resulting UTC sequence by local calendar year (including DST).
            foreach ([[(($year - 1).'1231'), (($year - 1).'1231')], [$year.'0101', $year.'1231']] as [$start, $end]) {
                $response = Http::acceptJson()->connectTimeout(8)->timeout(40)->withoutRedirecting()
                    ->get('https://power.larc.nasa.gov/api/temporal/hourly/point', $parameters + ['start' => $start, 'end' => $end]);
                $response->throw();
                if (strlen($response->body()) > 3000000) {
                    throw new RuntimeException('Unexpected weather response size.');
                }
                $datasets[] = $response->json();
            }

            return $this->normalizeWeather($datasets, $latitude, $longitude, $year);
        });
    }

    public function normalizeWeather(array $datasets, float $latitude, float $longitude, int $year): array
    {
        $hours = [];
        foreach ($datasets as $dataset) {
            $temperature = $dataset['properties']['parameter']['T2M'] ?? [];
            $humidity = $dataset['properties']['parameter']['RH2M'] ?? [];
            foreach ($temperature as $key => $value) {
                $key = (string) $key;
                if (! preg_match('/^\d{10}$/D', $key)) {
                    throw new RuntimeException('Invalid weather timestamp.');
                }
                $date = CarbonImmutable::createFromFormat('!YmdH', $key, 'UTC');
                if (! $date || $date->format('YmdH') !== $key) {
                    throw new RuntimeException('Invalid weather date.');
                }
                if ($date->setTimezone('Europe/Warsaw')->year !== $year) {
                    continue;
                }
                $rh = $humidity[$key] ?? null;
                if (! is_numeric($value) || ! is_numeric($rh) || $value < -90 || $value > 65 || $rh < 0 || $rh > 100) {
                    throw new RuntimeException('Missing or invalid weather measurement.');
                }
                $hours[$date->getTimestamp()] = [$date->getTimestamp(), (float) $value, (float) $rh];
            }
        }
        ksort($hours);
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, 'Europe/Warsaw');
        $end = $start->addYear();
        $expected = (int) (($end->getTimestamp() - $start->getTimestamp()) / 3600);
        if (count($hours) !== $expected) {
            throw new RuntimeException('Incomplete weather calendar year.');
        }
        foreach (array_values($hours) as $index => $hour) {
            if ($hour[0] !== $start->getTimestamp() + $index * 3600) {
                throw new RuntimeException('Non-contiguous weather timestamps.');
            }
        }

        return ['provider' => 'NASA POWER / MERRA-2', 'source_url' => 'https://power.larc.nasa.gov/docs/services/api/temporal/hourly/',
            'fetched_at' => now()->toIso8601String(), 'latitude' => $latitude, 'longitude' => $longitude, 'year' => $year,
            'timezone' => 'Europe/Warsaw', 'resolution_note' => 'Reanaliza siatkowa, nie pomiar ze stacji; teren górski i wybrzeże mogą lokalnie odbiegać od danych.',
            'hours' => array_values($hours)];
    }

    public function price(): array
    {
        try {
            $quote = Cache::remember('heat-certificate-quote-v1', now()->addHour(), fn () => $this->fetchPrice());

            return $quote + ['stale' => false];
        } catch (Throwable $e) {
            $last = Cache::get('heat-certificate-last-v1');
            if (is_array($last)) {
                return $last + ['stale' => true, 'warning' => 'Nie udało się odświeżyć. To ostatnia potwierdzona cena, nie aktualne notowanie.'];
            }
            throw $e;
        }
    }

    private function fetchPrice(): array
    {
        // Public session tables may be empty (licensed feed). Never infer a
        // price from a minimum/maximum, a replacement fee or a different index.
        try {
            $session = $this->page('https://tge.pl/prawa-majatkowe-rpm');
            $quote = $this->parseSession($session);
            if ($quote !== null) {
                Cache::put('heat-certificate-last-v1', $quote, now()->addYear());

                return $quote;
            }
        } catch (Throwable) {
            // Fall back to the latest published official monthly bulletin.
        }
        $listing = $this->page('https://tge.pl/dane-statystyczne');
        $xpath = $this->xpath($listing);
        $links = $xpath->query('//a[contains(@href,"aktualnosci-dane-statystyczne-czytaj")]');
        $urls = [];
        foreach ($links ?: [] as $link) {
            $href = html_entity_decode($link->getAttribute('href'), ENT_QUOTES | ENT_HTML5);
            $url = str_starts_with($href, '/') ? 'https://tge.pl'.$href : $href;
            if (preg_match('~^https://(?:www\.)?tge\.pl/aktualnosci-dane-statystyczne-czytaj\?~', $url)) {
                $urls[$url] = $url;
            }
        }
        foreach (array_slice($urls, 0, 3) as $url) {
            $quote = $this->parseMonthly($this->page($url), $url);
            if ($quote !== null) {
                Cache::put('heat-certificate-last-v1', $quote, now()->addYear());

                return $quote;
            }
        }
        throw new RuntimeException('No verified public PMEF_F price.');
    }

    public function parseMonthly(string $html, string $url): ?array
    {
        $xpath = $this->xpath($html);
        $text = preg_replace('/\s+/u', ' ', $xpath->document->textContent ?? '');
        if (! preg_match('/(?:Podsumowanie działalności TGE w|TGE w)\s+(\p{L}+)\s+(20\d{2})\s*r/u', $text, $period)
            || ! preg_match('/Średnia ważona cena sesyjna instrumentu PMEF_F wyniosła\s+([\d ]+,\d{2})\s*zł\/toe/u', $text, $price)) {
            return null;
        }
        $months = ['styczniu' => 1, 'lutym' => 2, 'marcu' => 3, 'kwietniu' => 4, 'maju' => 5, 'czerwcu' => 6, 'lipcu' => 7, 'sierpniu' => 8, 'wrześniu' => 9, 'październiku' => 10, 'listopadzie' => 11, 'grudniu' => 12];
        $month = $months[$period[1]] ?? null;
        if ($month === null) {
            return null;
        }
        $date = CarbonImmutable::create((int) $period[2], $month, 1)->endOfMonth();
        if ($date->isFuture()) {
            return null;
        }

        return $this->quote($this->number($price[1]), $date->toDateString(), 'monthly', $url);
    }

    public function parseSession(string $html): ?array
    {
        $xpath = $this->xpath($html);
        $date = null;
        foreach ($xpath->query('//input[@value]') ?: [] as $input) {
            $v = $input->getAttribute('value');
            if (preg_match('/^20\d{2}-\d{2}-\d{2}$/D', $v)) {
                $date = $v;
                break;
            }
        }
        if ($date === null || ! preg_match('/^20\d{2}-\d{2}-\d{2}$/D', $date)) {
            return null;
        }
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        if (! $parsed || $parsed->format('Y-m-d') !== $date || $parsed->isFuture() || $parsed->lt(now()->subDays(30)->startOfDay())) {
            return null;
        }
        foreach ($xpath->query('//tr') ?: [] as $row) {
            $cells = $xpath->query('./td', $row);
            if ($cells && $cells->length >= 2 && trim($cells->item(0)->textContent) === 'TGEeff') {
                $value = trim($cells->item(1)->textContent);
                if (preg_match('/^[\d\s\x{00a0}]+,\d{2}$/u', $value)) {
                    return $this->quote($this->number($value), $date, 'session', 'https://tge.pl/prawa-majatkowe-rpm');
                }
            }
        }

        return null;
    }

    private function number(string $value): float
    {
        return (float) str_replace(',', '.', preg_replace('/\s+/u', '', $value));
    }

    private function quote(float $price, string $date, string $kind, string $url): array
    {
        if ($price <= 0 || $price > 100000) {
            throw new RuntimeException('Invalid PMEF_F price.');
        }

        return ['price' => $price, 'unit' => 'PLN/toe', 'instrument' => 'PMEF_F', 'date' => $date, 'kind' => $kind,
            'source_url' => $url, 'checked_at' => now()->toIso8601String(),
            'note' => $kind === 'session' ? 'Indeks sesyjny TGEeff.' : 'Brak dostępnej ceny sesyjnej. Średnia miesięczna TGE — nie kurs dzisiejszej sesji.'];
    }

    private function page(string $url): string
    {
        $response = Http::withHeaders(['User-Agent' => 'ENESA heat recovery simulator; public data research'])->connectTimeout(5)->timeout(15)->withoutRedirecting()->get($url);
        $response->throw();
        if (strlen($response->body()) > 2000000) {
            throw new RuntimeException('Unexpected market response size.');
        }

        return $response->body();
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $old = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }

        return new DOMXPath($document);
    }
}
