<?php

namespace App\Modules\Orders\Services;

use Illuminate\Support\Str;

class CourtCatalog
{
    private ?array $data = null;

    private function data(): array
    {
        return $this->data ??= json_decode(file_get_contents(resource_path('data/orders/court-catalog.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($text))));
    }

    public function search(string $kind, string $query = '', int $limit = 20): array
    {
        $tokens = array_values(array_filter(explode(' ', $this->normalize($query)), fn ($token) => $token !== ''));
        $items = [];
        foreach ($this->data()[$kind === 'court' ? 'courts' : 'types'] as $index => $entry) {
            $text = $kind === 'court'
                ? $entry['value'].' '.$entry['city'].' '.$entry['code'].' '.implode(' ', $entry['aliases']).($entry['preferred_region'] ? ' Śląsk Śląskie' : '')
                : $entry['value'].' '.$entry['keywords'];
            $search = $this->normalize($text);
            foreach ($tokens as $token) {
                $abbreviation = $kind === 'court' && in_array($token, ['sa', 'so', 'sr', 'wsa', 'nsa', 'sn', 'wso', 'wsg'], true);
                if (($abbreviation && strtolower($entry['code']) !== $token) || (! $abbreviation && ! str_contains($search, $token))) {
                    continue 2;
                }
            }
            $priority = $kind === 'court' ? ($entry['city'] === 'Gliwice' ? 0 : ($entry['preferred_region'] ? 1 : 2)) : $index;
            $items[] = ['value' => $entry['value'], 'detail' => $kind === 'court' ? $entry['city'].($entry['preferred_region'] ? ' · Śląsk' : '').' · '.$entry['code'] : '',
                'priority' => $priority, 'sort' => $this->normalize($entry['value'])];
        }
        usort($items, fn ($a, $b) => [$a['priority'], $a['sort']] <=> [$b['priority'], $b['sort']]);

        return ['suggestions' => array_map(fn ($entry) => ['value' => $entry['value'], 'detail' => $entry['detail']], array_slice($items, 0, max(1, min(50, $limit)))), 'total' => count($items)];
    }
}
