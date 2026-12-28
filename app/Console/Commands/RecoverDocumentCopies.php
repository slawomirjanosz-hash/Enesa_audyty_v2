<?php

namespace App\Console\Commands;

use App\Models\IsoSectionDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RecoverDocumentCopies extends Command
{
    protected $signature = 'documents:recover-copies {--apply : Restore missing files from their original database bytes}';

    protected $description = 'Recover original ISO document bytes without regenerating or changing historical records';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $available = $restored = $missing = 0;
        foreach (IsoSectionDocument::query()->cursor() as $document) {
            if ($disk->exists($document->stored_path)) {
                continue;
            }
            $bytes = filled($document->content_base64) ? base64_decode($document->content_base64, true) : false;
            if ($bytes === false || strlen($bytes) !== (int) $document->size) {
                $missing++;

                continue;
            }
            $available++;
            if (! $this->option('apply')) {
                continue;
            }
            $temporary = 'document-recovery-tmp/'.Str::uuid();
            try {
                if (! $disk->put($temporary, $bytes) || hash('sha256', $disk->get($temporary)) !== hash('sha256', $bytes)) {
                    throw new RuntimeException('An original document copy could not be verified.');
                }
                if ($disk->exists($document->stored_path)) {
                    continue;
                }
                if (! $disk->move($temporary, $document->stored_path)) {
                    throw new RuntimeException('An original document copy could not be restored.');
                }
            } finally {
                $disk->delete($temporary);
            }
            $restored++;
        }
        $this->line(json_encode(['original_copies_available' => $available, 'restored' => $restored, 'without_original_copy' => $missing]));

        return self::SUCCESS;
    }
}
