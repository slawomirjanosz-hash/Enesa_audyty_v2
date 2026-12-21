<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

class DocumentImagePreview
{
    /** Called only after the existing download route has authorized this document. */
    public function response(Document $document): BinaryFileResponse
    {
        $format = $document->imagePreviewFormat();
        abort_unless(in_array($format, ['tiff', 'heic'], true), 415, 'Ten format nie wymaga konwersji podglądu.');
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->stored_path), 404);
        abort_if($disk->size($document->stored_path) > 20 * 1024 * 1024, 413);
        $rateKey = 'image-preview:'.hash('sha256', (string) (request()->user()?->id ?? request()->ip()));
        abort_if(RateLimiter::tooManyAttempts($rateKey, 30), 429, 'Odczekaj chwilę przed kolejnym podglądem.');
        RateLimiter::hit($rateKey, 60);
        $binary = config('documents.image_converter') ?: (new ExecutableFinder)->find('magick');
        if (! $binary && PHP_OS_FAMILY !== 'Windows') {
            $binary = (new ExecutableFinder)->find('convert');
        }
        abort_unless($binary, 503, 'Konwerter podglądu jest chwilowo niedostępny.');
        $directory = storage_path('app/private/image-preview-tmp');
        abort_unless(is_dir($directory) || @mkdir($directory, 0700, true) || is_dir($directory), 503);
        $output = tempnam($directory, 'preview-');
        abort_unless($output, 503);
        try {
            $result = Process::timeout(20)->run([
                $binary, '-limit', 'memory', '128MiB', '-limit', 'map', '128MiB', '-limit', 'disk', '256MiB',
                '-limit', 'width', '20000', '-limit', 'height', '20000', '-limit', 'thread', '1', '-limit', 'time', '15',
                $format.':'.$disk->path($document->stored_path).'[0]', '-auto-orient', '-thumbnail', '2400x2400>',
                '-strip', '-background', 'white', '-alpha', 'remove', '-quality', '88', 'jpeg:'.$output,
            ]);
            abort_unless($result->successful() && is_file($output) && filesize($output) > 0 && exif_imagetype($output) === IMAGETYPE_JPEG, 422, 'Nie można odczytać tego zdjęcia.');

            return response()->file($output, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
        } catch (Throwable $exception) {
            @unlink($output);
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }
            abort(422, 'Nie można odczytać tego zdjęcia.');
        }
    }
}
