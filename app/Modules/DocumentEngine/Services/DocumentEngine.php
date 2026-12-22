<?php

namespace App\Modules\DocumentEngine\Services;

use App\Modules\DocumentEngine\Jobs\RenderDocumentVersion;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use App\Modules\DocumentEngine\Models\GeneratedDocument;
use App\Modules\DocumentEngine\Models\GeneratedDocumentVersion;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentEngine
{
    public function create(string $subjectType, int $subjectId, string $title, int $actor): GeneratedDocument
    {
        return GeneratedDocument::create(['subject_type' => $subjectType, 'subject_id' => $subjectId, 'title' => $title, 'created_by' => $actor]);
    }

    public function revise(GeneratedDocument $document, DocumentTemplateVersion $template, array $data, int $actor, array $sourceMissing = [], bool $queue = true): GeneratedDocumentVersion
    {
        abort_unless($template->template->active, 422, 'Szablon został wyłączony.');
        $validated = app(TemplateSchema::class)->payload($template->fields, $data);

        return DB::transaction(function () use ($document, $template, $validated, $actor, $sourceMissing, $queue) {
            GeneratedDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
            $version = $document->versions()->create(['number' => ($document->versions()->max('number') ?? 0) + 1,
                'document_template_version_id' => $template->id, 'payload' => $validated['payload'],
                'missing_fields' => array_values(array_unique(array_merge($validated['missing'], $sourceMissing))),
                'created_by' => $actor, 'disk' => config('document-engine.disk'), 'status' => 'queued']);
            if ($queue) {
                RenderDocumentVersion::dispatch($version->id)->afterCommit();
            }

            return $version;
        });
    }

    public function render(GeneratedDocumentVersion $version): void
    {
        if (! GeneratedDocumentVersion::whereKey($version->id)->where('status', 'queued')->update(['status' => 'rendering'])) {
            return;
        }
        $directory = storage_path('app/private/document-render/'.Str::uuid());
        (new Filesystem)->makeDirectory($directory, 0700, true);
        $paths = [];
        try {
            $docx = $directory.'/document.docx';
            app(DocxTemplates::class)->render($version->templateVersion, $version->payload, $docx);
            $pdf = app(LibreOfficePdf::class)->convert($docx, $directory);
            $prefix = 'document-engine/documents/'.$version->generated_document_id.'/'.$version->id.'/';
            foreach (['docx' => $docx, 'pdf' => $pdf] as $extension => $source) {
                $paths[$extension] = $prefix.Str::uuid().'.'.$extension;
                if (! Storage::disk($version->disk)->put($paths[$extension], file_get_contents($source))) {
                    throw new \RuntimeException('Nie zapisano dokumentu.');
                }
            }
            $version->update(['status' => 'ready', 'docx_path' => $paths['docx'], 'pdf_path' => $paths['pdf'],
                'docx_sha256' => hash_file('sha256', $docx), 'pdf_sha256' => hash_file('sha256', $pdf), 'error' => null]);
        } catch (\Throwable $e) {
            foreach ($paths as $path) {
                Storage::disk($version->disk)->delete($path);
            }
            $version->update(['status' => 'failed', 'error' => 'Nie udało się przygotować plików. Sprawdź szablon i dostępność konwertera PDF.']);
            report($e);
        } finally {
            (new Filesystem)->deleteDirectory($directory);
        }
    }

    public function approve(GeneratedDocumentVersion $version, int $actor): void
    {
        DB::transaction(function () use ($version, $actor) {
            $document = GeneratedDocument::whereKey($version->generated_document_id)->lockForUpdate()->firstOrFail();
            $current = $document->versions()->firstOrFail();
            if ($current->id !== $version->id || $current->status !== 'ready' || count($current->missing_fields)) {
                throw ValidationException::withMessages(['document' => 'Zatwierdzić można aktualną, gotową wersję bez brakujących danych.']);
            }
            $this->bytes($current, 'docx');
            $this->bytes($current, 'pdf');
            $current->update(['approved_by' => $actor, 'approved_at' => now()]);
        });
    }

    public function bytes(GeneratedDocumentVersion $version, string $format, bool $forSending = false): string
    {
        abort_unless(in_array($format, ['docx', 'pdf'], true), 404);
        abort_unless($version->status === 'ready', 409, 'Pliki nie są jeszcze gotowe.');
        if ($forSending) {
            abort_unless($version->isApproved() && $version->document->versions()->first()->id === $version->id, 422, 'Dokument wymaga zatwierdzenia aktualnej wersji.');
        }
        $path = $version->getAttribute($format.'_path');
        $expected = $version->getAttribute($format.'_sha256');
        abort_unless($path && $expected, 404);
        $bytes = Storage::disk($version->disk)->get($path);
        abort_unless(is_string($bytes) && hash_equals($expected, hash('sha256', $bytes)), 409, 'Plik nie jest zgodny z zapisaną wersją.');

        return $bytes;
    }
}
