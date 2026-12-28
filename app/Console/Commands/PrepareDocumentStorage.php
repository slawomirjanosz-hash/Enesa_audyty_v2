<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

class PrepareDocumentStorage extends Command
{
    protected $signature = 'documents:prepare-storage';

    protected $description = 'Verify persistent private storage and copy legacy files without removing originals';

    public function handle(): int
    {
        $target = rtrim(Storage::disk('local')->path(''), '/\\');
        $source = rtrim(config('filesystems.legacy_private_root'), '/\\');
        $mount = rtrim((string) config('filesystems.persistent_mount'), '/\\');
        if ($mount !== '' && ! $this->within($target, $mount)) {
            $this->error('Private document storage is outside the persistent volume. Startup stopped to protect uploads.');

            return self::FAILURE;
        }
        if ($target === $source || ! is_dir($source)) {
            return self::SUCCESS;
        }
        if ($mount === '') {
            throw new RuntimeException('An explicit persistent mount is required for a private-storage migration.');
        }
        $marker = $target.'/.legacy-import-complete.json';
        if (is_file($marker)) {
            $state = json_decode(file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
            if (($state['source'] ?? null) !== $source) {
                throw new RuntimeException('Private-storage migration source changed; manual review is required.');
            }

            return self::SUCCESS;
        }
        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            fn ($entry) => ! $entry->isLink() && ! $this->within($entry->getPathname(), $target)
                && ! in_array($entry->getFilename(), ['lost+found', '.durability-migration'], true)
        ));
        $copied = 0;
        foreach ($files as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $destination = $target.substr($file->getPathname(), strlen($source));
            $hash = hash_file('sha256', $file->getPathname());
            if (is_file($destination)) {
                if (hash_file('sha256', $destination) !== $hash) {
                    throw new RuntimeException('Private-storage migration found a conflicting file; neither copy was changed.');
                }

                continue;
            }
            if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0700, true)) {
                throw new RuntimeException('Cannot create persistent private storage.');
            }
            if (! copy($file->getPathname(), $destination) || hash_file('sha256', $destination) !== $hash) {
                throw new RuntimeException('Private-storage copy could not be verified; originals were preserved.');
            }
            chmod($destination, 0600);
            $copied++;
        }
        if (! is_dir($target) && ! mkdir($target, 0700, true)) {
            throw new RuntimeException('Cannot initialize persistent private storage.');
        }
        if (file_put_contents($marker, json_encode(['source' => $source, 'version' => 1], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('Cannot complete the private-storage migration.');
        }
        chmod($marker, 0600);
        $this->info('Persistent private storage verified. Copied files: '.$copied.'. Originals preserved.');

        return self::SUCCESS;
    }

    private function within(string $path, string $root): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = str_replace('\\', '/', $root);

        return $path === $root || str_starts_with($path, $root.'/');
    }
}
