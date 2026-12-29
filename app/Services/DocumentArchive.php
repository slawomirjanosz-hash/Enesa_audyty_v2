<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class DocumentArchive
{
    public const MAX_FILES = 100;

    public const MAX_BYTES = 1073741824;

    /** @param Collection<int, Document> $documents */
    public function download(Collection $documents): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $bytes = 0;
        foreach ($documents as $document) {
            abort_unless($disk->exists($document->stored_path), 404, 'Jeden z zaznaczonych plików nie jest dostępny na dysku.');
            $bytes += $disk->size($document->stored_path);
            abort_if($bytes > self::MAX_BYTES, 413, 'Zaznaczone pliki przekraczają łącznie 1 GB. Pobierz je w mniejszych grupach.');
        }

        $path = tempnam(sys_get_temp_dir(), 'document-zip-');
        abort_if($path === false, 500, 'Nie udało się przygotować archiwum. Spróbuj ponownie.');
        $zip = new ZipArchive;
        $opened = false;
        $ready = false;
        try {
            $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
            abort_unless($opened, 500, 'Nie udało się przygotować archiwum.');
            $names = [];
            foreach ($documents as $document) {
                $name = $this->entryName($document->displayFilename(), $document->id, $names);
                abort_unless($zip->addFile($disk->path($document->stored_path), $name), 500, 'Nie udało się dodać pliku do archiwum.');
                $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 1);
            }
            $closed = @$zip->close();
            $opened = false;
            abort_unless($closed, 500, 'Nie udało się przygotować pełnego archiwum. Spróbuj ponownie.');
            $response = response()->download($path, 'Dokumenty_'.now()->format('Ymd_His').'.zip', [
                'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store',
            ])->deleteFileAfterSend(true);
            $ready = true;

            return $response;
        } finally {
            if ($opened) {
                @$zip->close();
            }
            if (! $ready && is_file($path)) {
                unlink($path);
            }
        }
    }

    private function entryName(string $filename, int $id, array &$names): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = rtrim(preg_replace('/[\x00-\x1f\x7f<>:"|?*]/u', '_', $filename) ?? '', '. ');
        $filename = $filename !== '' ? $filename : 'Dokument-'.$id;
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $candidate = $filename;
        $number = 1;
        while (isset($names[mb_strtolower($candidate)])) {
            $candidate = $base.' ('.++$number.')'.($extension !== '' ? '.'.$extension : '');
        }
        $names[mb_strtolower($candidate)] = true;

        return $candidate;
    }
}
