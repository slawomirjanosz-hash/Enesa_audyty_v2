<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyAddressCompletion;
use Illuminate\Console\Command;

class CompleteCompanyAddresses extends Command
{
    protected $signature = 'companies:complete-addresses {--apply : Zapisz potwierdzone brakujące dane} {--limit=100 : Maksymalna liczba sprawdzanych firm}';

    protected $description = 'Uzupełnia brakujące kody klientów i dostawców tylko przy zgodnym adresie; domyślnie pokazuje plan bez zapisu';

    public function handle(CompanyAddressCompletion $completion): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error('Limit musi być liczbą od 1 do 100.');

            return self::INVALID;
        }
        $companies = Company::whereNull('archived_at')->whereIn('company_type', ['client', 'supplier'])
            ->where(fn ($query) => $query->whereNull('postcode')->orWhereRaw("TRIM(postcode) = ''"))
            ->orderBy('id')->limit($limit)->get();
        $apply = (bool) $this->option('apply');
        $ready = $saved = 0;
        $rows = [];
        foreach ($companies as $company) {
            $plan = $completion->plan($company);
            $status = $plan['status'];
            if ($status === 'ready') {
                $ready++;
                if ($apply) {
                    $status = $completion->apply($company, $plan['changes']) ? 'saved' : 'changed_during_lookup';
                    $saved += (int) ($status === 'saved');
                }
            }
            $rows[] = [$company->id, $company->name, $company->company_type, $status, $plan['source'], $plan['changes']['postcode'] ?? ''];
        }
        $this->table(['ID', 'Firma', 'Rodzaj', 'Wynik', 'Źródło', 'Kod pocztowy'], $rows);
        $this->info('Sprawdzono: '.$companies->count().'. Potwierdzone: '.$ready.'. Zapisane: '.$saved.'.');
        if (! $apply) {
            $this->comment('Tryb podglądu: dane nie zostały zmienione.');
        }

        return self::SUCCESS;
    }
}
