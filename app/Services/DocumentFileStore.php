<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DocumentFileStore
{
    public function create(string $path, string $contents, array $attributes): Document
    {
        return $this->persist($path, $contents, fn () => Document::create([...$attributes, 'stored_path' => $path]));
    }

    public function persist(string $path, string $contents, callable $save): Document
    {
        $disk = Storage::disk('local');
        abort_if($disk->exists($path), 409, 'Plik o tej ścieżce już istnieje.');
        abort_unless($disk->put($path, $contents), 500, 'Nie udało się zapisać pliku. Spróbuj ponownie.');
        try {
            return DB::transaction($save);
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
    }
}
