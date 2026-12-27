<?php

namespace App\Console\Commands;

use App\Services\DictationTranscriber;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class CheckDictation extends Command
{
    protected $signature = 'dictation:check {file?} {--expect=}';

    protected $description = 'Sprawdza lokalny silnik dyktowania, opcjonalnie na wskazanym nagraniu testowym';

    public function handle(DictationTranscriber $transcriber): int
    {
        if (! $transcriber->available()) {
            $this->error('Silnik dyktowania nie jest zainstalowany.');

            return self::FAILURE;
        }
        (new Process([config('dictation.binary'), '--help']))->setTimeout(15)->mustRun();
        if ($file = $this->argument('file')) {
            $text = $transcriber->transcribe((string) Str::uuid(), file_get_contents($file));
            if ($this->option('expect') && ! str_contains(mb_strtolower($text), mb_strtolower($this->option('expect')))) {
                $this->error('Wynik nie zawiera oczekiwanego słowa testowego.');

                return self::FAILURE;
            }
        }
        $this->info('Silnik dyktowania działa.');

        return self::SUCCESS;
    }
}
