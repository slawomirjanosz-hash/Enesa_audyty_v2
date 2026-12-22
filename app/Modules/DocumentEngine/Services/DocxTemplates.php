<?php

namespace App\Modules\DocumentEngine\Services;

use App\Modules\DocumentEngine\Models\DocumentTemplate;
use App\Modules\DocumentEngine\Models\DocumentTemplateVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\TemplateProcessor;
use ZipArchive;

class DocxTemplates
{
    public function inspect(string $path, array $fields): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Wybierz prawidłowy plik DOCX.']);
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $total += $stat['size'];
                if ($total > 30 * 1024 * 1024 || $zip->numFiles > 1500) {
                    throw ValidationException::withMessages(['file' => 'Szablon jest zbyt duży.']);
                }
                $name = $stat['name'];
                if (preg_match('~(vbaProject|embeddings/|activeX/|\.\./)~i', $name)) {
                    throw ValidationException::withMessages(['file' => 'Szablon nie może zawierać makr ani osadzonych programów.']);
                }
                if (str_ends_with($name, '.rels') && preg_match('/TargetMode=["\x27]External/i', $zip->getFromIndex($i))) {
                    throw ValidationException::withMessages(['file' => 'Usuń z szablonu odwołania do zasobów zewnętrznych. Logo należy osadzić w pliku.']);
                }
                if (str_ends_with($name, '.xml') && preg_match('/<!DOCTYPE|<!ENTITY/i', $zip->getFromIndex($i))) {
                    throw ValidationException::withMessages(['file' => 'Niedozwolona struktura XML.']);
                }
            }
            if ($zip->locateName('word/document.xml') === false || $zip->locateName('[Content_Types].xml') === false) {
                throw ValidationException::withMessages(['file' => 'Plik nie jest dokumentem Word.']);
            }
        } finally {
            $zip->close();
        }
        $processor = new TemplateProcessor($path);
        $allowed = [];
        foreach ($fields as $field) {
            $key = $field['name'];
            if ($field['type'] === 'text') {
                $expected = [$key];
            } elseif ($field['type'] === 'table') {
                $expected = array_map(fn ($c) => $key.'.'.$c, $field['columns']);
            } else {
                $expected = [$key, '/'.$key, $key.'.text'];
            }
            $allowed = array_merge($allowed, $expected);
            foreach ($expected as $variable) {
                if (! in_array($variable, $processor->getVariables(), true)) {
                    throw ValidationException::withMessages(['file' => 'W szablonie brakuje zmiennej: '.$variable]);
                }
            }
        }
        $unknown = array_diff($processor->getVariables(), $allowed);
        if ($unknown) {
            throw ValidationException::withMessages(['fields' => 'Opisz zmienne użyte w szablonie: '.implode(', ', $unknown)]);
        }
    }

    public function publish(DocumentTemplate $template, string $source, array $fields, int $actor, ?string $notes = null): DocumentTemplateVersion
    {
        $fields = app(TemplateSchema::class)->fields($fields);
        $this->inspect($source, $fields);
        $disk = config('document-engine.disk');
        $path = 'document-engine/templates/'.Str::uuid().'.docx';
        if (! Storage::disk($disk)->put($path, file_get_contents($source))) {
            throw new \RuntimeException('Nie zapisano szablonu.');
        }
        try {
            return DB::transaction(function () use ($template, $source, $fields, $actor, $notes, $disk, $path) {
                DocumentTemplate::whereKey($template->id)->lockForUpdate()->firstOrFail();

                return $template->versions()->create(['number' => ($template->versions()->max('number') ?? 0) + 1,
                    'fields' => $fields, 'disk' => $disk, 'path' => $path, 'sha256' => hash_file('sha256', $source), 'created_by' => $actor, 'notes' => $notes]);
            });
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete($path);
            throw $e;
        }
    }

    public function render(DocumentTemplateVersion $version, array $data, string $output): void
    {
        $source = tempnam(sys_get_temp_dir(), 'docx-template-');
        try {
            $bytes = Storage::disk($version->disk)->get($version->path);
            if ($bytes === null || ! hash_equals($version->sha256, hash('sha256', $bytes))) {
                throw new \RuntimeException('Niezgodność wersji szablonu.');
            }
            file_put_contents($source, $bytes);
            Settings::setOutputEscapingEnabled(true);
            $p = new TemplateProcessor($source);
            foreach ($version->fields as $field) {
                $key = $field['name'];
                $value = $data[$key] ?? null;
                if ($field['type'] === 'text') {
                    $p->setValue($key, $value ?? '');
                } elseif ($field['type'] === 'table') {
                    $rows = array_map(function ($row) use ($key) {
                        $result = [];
                        foreach ($row as $column => $text) {
                            $result[$key.'.'.$column] = $text ?? '';
                        }

                        return $result;
                    }, $value ?? []);
                    $p->cloneRowAndSetValues($key.'.'.$field['columns'][0], $rows);
                } else {
                    $items = $field['type'] === 'section' ? (filled($value) ? [$value] : []) : ($value ?? []);
                    $p->cloneBlock($key, count($items), true, true);
                    foreach ($items as $index => $text) {
                        $p->setValue($key.'.text#'.($index + 1), $text);
                    }
                }
            }
            $p->saveAs($output);
            // Never distribute unresolved template tokens.
            if ((new TemplateProcessor($output))->getVariables()) {
                throw new \RuntimeException('Dokument zawiera nieuzupełnione zmienne.');
            }
        } finally {
            @unlink($source);
        }
    }
}
