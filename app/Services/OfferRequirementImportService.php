<?php

namespace App\Services;

use App\Models\CompanySettings;
use App\Models\Offer;
use App\Models\Project;
use App\Models\ProjectRequirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OfferRequirementImportService
{
    public function canImport(User $user): bool
    {
        return ! $user->hasFullReadOnlyAccess() && CompanySettings::moduleIsEnabled('offers')
            && app(AuditorAccessService::class)->canAccessOffers($user)
            && (app(AuditorAccessService::class)->hasFullAccess($user) || $user->can('projects.requirements.manage'))
            && ($user->hasRole('superadmin') || ($user->can('projects.requirements.material_prices.view') && $user->can('projects.requirements.service_prices.view')));
    }

    public function availableOffers(User $user): Builder
    {
        $access = app(AuditorAccessService::class);
        $query = Offer::query()->where('is_template', false)->whereNotNull('company_id');
        $access->scopeByCompanyAccess($query, $user, 'can_view_offers');
        $access->scopeByCompanyAccess($query, $user, 'can_view_offer_prices');

        return $query;
    }

    public function extract(Offer $offer): array
    {
        $sections = $offer->price_sections ?? [];
        $rows = [];
        $invalid = 0;
        $occurrences = [];
        foreach (is_array($sections) ? $sections : [] as $section) {
            if (! is_array($section) || ! is_array($section['rows'] ?? null)) {
                $invalid++;

                continue;
            }
            $group = is_scalar($section['name'] ?? null) ? trim(strip_tags((string) $section['name'])) : 'Wycena';
            foreach ($section['rows'] as $row) {
                if (! is_array($row) || ! is_scalar($row['opis'] ?? null) || (isset($row['jedn']) && ! is_scalar($row['jedn']))) {
                    $invalid++;

                    continue;
                }
                $name = trim(strip_tags((string) ($row['opis'] ?? '')));
                $unit = trim(strip_tags((string) ($row['jedn'] ?? ''))) ?: 'szt.';
                $quantity = $this->number($row['ilosc'] ?? null);
                $price = blank($row['cena_jedn'] ?? null) ? null : $this->number($row['cena_jedn']);
                $cost = $price === null || $quantity === null ? null : round($quantity * $price, 2);
                if ($name === '' || mb_strlen($unit) > 30 || $quantity === null || $quantity <= 0 || $quantity > 9999999999.99
                    || (! blank($row['cena_jedn'] ?? null) && ($price === null || $price < 0)) || ($cost !== null && $cost > 9999999999999.99)) {
                    $invalid++;

                    continue;
                }
                $base = hash('sha256', json_encode([$group, $name, $unit, $quantity, $price]));
                $occurrences[$base] = ($occurrences[$base] ?? 0) + 1;
                $key = hash('sha256', $base.':'.$occurrences[$base]);
                $serviceUnit = in_array(Str::lower(str_replace(['.', ' '], '', $unit)), ['usł', 'usl', 'usługa', 'usluga', 'h', 'godz', 'rbh', 'r-g', 'roboczogodzina'], true);
                $rows[$key] = ['name' => mb_strlen($name) > 255 ? mb_substr($name, 0, 254).'…' : $name, 'description' => mb_strlen($name) > 255 ? $name : null,
                    'group_name' => Str::limit($group, 120, ''), 'quantity' => $quantity, 'unit' => $unit,
                    'unit_cost' => $price, 'estimated_cost' => $cost, 'type' => $serviceUnit ? 'service' : 'material'];
                if (count($rows) > 2000) {
                    throw ValidationException::withMessages(['offer_id' => 'Oferta zawiera więcej niż 2000 pozycji. Podziel import na mniejsze oferty.']);
                }
            }
        }

        return ['rows' => $rows, 'invalid' => $invalid, 'version' => hash('sha256', json_encode($sections))];
    }

    private function number(mixed $value): ?float
    {
        if (! is_scalar($value) || is_bool($value)) {
            return null;
        }
        $value = str_replace(["\xc2\xa0", ' ', ','], ['', '', '.'], (string) $value);

        return is_numeric($value) && is_finite((float) $value) ? round((float) $value, 2) : null;
    }

    public function import(Project $project, Offer $offer, array $keys, array $types, string $version, User $actor): array
    {
        return DB::transaction(function () use ($project, $offer, $keys, $types, $version, $actor) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canImport($actor), 403);
            $source = $this->availableOffers($actor)->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('viewPrices', $source);
            $preview = $this->extract($source);
            abort_unless(hash_equals($preview['version'], $version), 409, 'Oferta zmieniła się od wyświetlenia podglądu. Wczytaj jej pozycje ponownie.');
            $inserted = 0;
            $duplicates = 0;
            foreach ($keys as $key) {
                if (! isset($preview['rows'][$key], $types[$key])) {
                    throw ValidationException::withMessages(['row_keys' => 'Wybierz pozycje z aktualnego podglądu oferty i ich typ.']);
                }
                if ($project->requirements()->where('source_offer_id', $source->id)->where('source_offer_row_key', $key)->exists()) {
                    $duplicates++;

                    continue;
                }
                $row = $preview['rows'][$key];
                $requirement = new ProjectRequirement;
                $row['description'] = 'Pozycja z oferty '.$source->fullNumber().($row['description'] ? "\n".$row['description'] : '');
                $requirement->fill(collect($row)->except(['unit_cost', 'type'])->all() + [
                    'project_id' => $project->id, 'type' => $types[$key], 'status' => 'planned',
                    'created_by' => $actor->id,
                ]);
                $requirement->forceFill(['source_offer_id' => $source->id, 'source_offer_row_key' => $key])->save();
                $inserted++;
            }

            return compact('inserted', 'duplicates');
        }, 3);
    }
}
