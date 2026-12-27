<?php

namespace App\Console\Commands;

use App\Models\DictationRecording;
use App\Services\DictationTranscriber;
use Illuminate\Console\Command;

class PruneDictation extends Command
{
    protected $signature = 'dictation:prune';

    protected $description = 'Usuwa wygasłe, tymczasowe nagrania i transkrypcje';

    public function handle(DictationTranscriber $transcriber): int
    {
        DictationRecording::where('expires_at', '<=', now())->eachById(function ($record) use ($transcriber) {
            $transcriber->cleanup($record->id);
            $record->delete();
        });

        return self::SUCCESS;
    }
}
