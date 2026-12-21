<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CheckLawDeployment extends Command
{
    protected $signature = 'orders:deployment-check {--storage}';

    protected $description = 'Sprawdza wdrożenie kancelarii bez wyświetlania danych dostępowych';

    public function handle(): int
    {
        $checks = [
            'Profil kancelarii' => config('orders.profile') === 'law',
            'Baza PostgreSQL' => DB::getDriverName() === 'pgsql',
            'Tabele zleceń' => Schema::hasTable('legal_orders') && Schema::hasColumn('documents', 'legal_disk'),
            'Konto superadministratora' => User::where('email', config('superadmin.email'))->whereHas('roles', fn ($q) => $q->where('name', 'superadmin'))->exists(),
            'Adres HTTPS' => str_starts_with(config('app.url'), 'https://'),
            'Tryb produkcyjny' => app()->environment('production') && ! config('app.debug'),
            'Authenticator' => config('security.totp.enabled'),
            'Prywatny magazyn S3' => config('orders.document_disk') === 's3',
        ];
        if ($this->option('storage')) {
            $path = '.deployment-check/'.Str::uuid().'.txt';
            $disk = Storage::disk(config('orders.document_disk'));
            try {
                $checks['Zapis i odczyt dokumentów'] = $disk->put($path, 'Kancelaria deployment check') && $disk->get($path) === 'Kancelaria deployment check';
            } catch (\Throwable $e) {
                $checks['Zapis i odczyt dokumentów'] = false;
            } finally {
                try {
                    $disk->delete($path);
                } catch (\Throwable $e) {
                }
            }
        }
        foreach ($checks as $name => $ok) {
            $this->line(($ok ? 'OK: ' : 'BŁĄD: ').$name);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
