<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CompanyAddressCompletion
{
    public function __construct(private CompanyDataLookup $lookup) {}

    /** @return array{status: string, source: string, changes: array<string, string>} */
    public function plan(Company $company): array
    {
        $skip = fn (string $status, string $source = ''): array => ['status' => $status, 'source' => $source, 'changes' => []];
        if (trim((string) $company->postcode) !== '' || $company->archived_at) {
            return $skip('already_complete_or_archived');
        }
        $nip = Company::normalizeNip($company->nip);
        if (! preg_match('/^\d{10}$/D', (string) $nip)) {
            return $skip('missing_nip');
        }
        $settings = $company->is_owner ? CompanySettings::first() : null;
        if ($settings && Company::normalizeNip($settings->nip) === $nip && trim((string) $settings->postcode) !== '') {
            $data = $settings->only(['address', 'city', 'postcode']) + ['source' => 'company_settings'];
        } else {
            try {
                $data = $this->lookup->lookup($nip);
            } catch (Throwable) {
                return $skip('registry_unavailable');
            }
        }
        $source = (string) ($data['source'] ?? '');
        $postcode = trim((string) ($data['postcode'] ?? ''));
        if (! preg_match('/^\d{2}-\d{3}$/D', $postcode)) {
            return $skip('source_without_postcode', $source);
        }
        foreach (['address', 'city'] as $field) {
            $current = trim((string) $company->{$field});
            $incoming = trim((string) ($data[$field] ?? ''));
            if ($incoming === '' || ($current !== '' && $this->normalized($current) !== $this->normalized($incoming))) {
                return $skip('address_mismatch', $source);
            }
        }
        $changes = ['postcode' => $postcode];
        foreach (['address', 'city'] as $field) {
            if (trim((string) $company->{$field}) === '') {
                $changes[$field] = trim((string) $data[$field]);
            }
        }

        return ['status' => 'ready', 'source' => $source, 'changes' => $changes];
    }

    /** @param array<string, string> $changes */
    public function apply(Company $original, array $changes): bool
    {
        return DB::transaction(function () use ($original, $changes): bool {
            $current = Company::lockForUpdate()->find($original->id);
            if (! $current || $current->archived_at || trim((string) $current->postcode) !== '') {
                return false;
            }
            foreach (['nip', 'address', 'city'] as $field) {
                if ((string) $current->{$field} !== (string) $original->{$field}) {
                    return false;
                }
            }
            $current->fill(array_intersect_key($changes, array_flip(['postcode', 'address', 'city'])))->save();

            return true;
        });
    }

    private function normalized(string $value): string
    {
        $value = Str::upper(Str::ascii(trim($value)));
        $value = preg_replace('/^(ULICA|UL\.?|ALEJA|AL\.?|PLAC|PL\.?)\s+/', '', $value) ?? $value;

        // Keep unit and number separators: building 12 must not match building 1/2.
        return preg_replace('/[^A-Z0-9\/-]/', '', $value) ?? $value;
    }
}
