<?php

namespace App\Console\Commands;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendarService;
use Illuminate\Console\Command;

class SyncGoogleCalendars extends Command
{
    protected $signature = 'calendar:sync-google';

    protected $description = 'Synchronizuje wybrane zadania i spotkania z kalendarzami Google pracowników';

    public function handle(GoogleCalendarService $google): int
    {
        if (! $google->configured()) {
            return self::SUCCESS;
        }
        GoogleCalendarConnection::orderBy('id')->chunkById(50, function ($connections) use ($google) {
            foreach ($connections as $connection) {
                $google->sync($connection);
            }
        });

        return self::SUCCESS;
    }
}
