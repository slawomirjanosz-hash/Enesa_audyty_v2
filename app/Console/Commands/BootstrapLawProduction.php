<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BootstrapLawProduction extends Command
{
    protected $signature = 'orders:bootstrap';

    protected $description = 'Inicjalizuje produkcyjną kancelarię z blokadą współbieżnych wdrożeń';

    public function handle(): int
    {
        if (config('orders.profile') !== 'law') {
            $this->error('Wymagany profil kancelarii.');

            return self::FAILURE;
        }
        $locked = false;
        try {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_lock(641297315)');
                $locked = true;
            }
            foreach ([['migrate', ['--force' => true, '--no-interaction' => true]], ['orders:configure', ['--name' => 'Kancelaria']], ['db:seed', ['--class' => 'SuperAdminSeeder', '--force' => true, '--no-interaction' => true]]] as [$command,$arguments]) {
                $status = $this->call($command, $arguments);
                if ($status !== 0) {
                    return $status;
                }
            }

            return self::SUCCESS;
        } finally {
            if ($locked) {
                DB::select('SELECT pg_advisory_unlock(641297315)');
            }
        }
    }
}
