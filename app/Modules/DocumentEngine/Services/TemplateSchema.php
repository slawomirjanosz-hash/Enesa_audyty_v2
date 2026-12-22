<?php

namespace App\Modules\DocumentEngine\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TemplateSchema
{
    public function fields(array $fields): array
    {
        Validator::make(['fields' => $fields], [
            'fields' => 'required|array|min:1|max:80',
            'fields.*.name' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,50}$/', 'distinct'],
            'fields.*.label' => 'required|string|max:150',
            'fields.*.type' => 'required|in:text,paragraphs,table,numbered_list,section',
            'fields.*.required' => 'required|boolean',
            'fields.*.columns' => 'sometimes|array|min:1|max:12',
            'fields.*.columns.*' => ['string', 'regex:/^[a-z][a-z0-9_]{0,50}$/', 'distinct'],
        ])->validate();
        foreach ($fields as $field) {
            if ($field['type'] === 'table' && empty($field['columns'])) {
                throw ValidationException::withMessages(['fields' => 'Tabela wymaga nazw kolumn.']);
            }
        }

        return array_map(fn ($f) => array_intersect_key($f, array_flip(['name', 'label', 'type', 'required', 'columns'])), $fields);
    }

    public function payload(array $fields, array $data): array
    {
        $rules = [];
        foreach ($fields as $f) {
            $key = $f['name'];
            // Incomplete drafts are allowed, approval is blocked independently.
            if (in_array($f['type'], ['text', 'section'])) {
                $rules[$key] = 'nullable|string|max:80000';
            } elseif ($f['type'] === 'table') {
                $rules[$key] = 'sometimes|array|max:1000';
                $rules[$key.'.*'] = 'array:'.implode(',', $f['columns']);
                foreach ($f['columns'] as $column) {
                    $rules[$key.'.*.'.$column] = 'present|nullable|string|max:10000';
                }
            } else {
                $rules[$key] = 'sometimes|array|max:400';
                $rules[$key.'.*'] = 'required|string|max:15000';
            }
        }
        $clean = Validator::make($data, $rules)->validate();
        $missing = [];
        foreach ($fields as $f) {
            $value = $clean[$f['name']] ?? null;
            if ($f['required'] && (blank($value) || (is_array($value) && ! count($value)))) {
                $missing[] = $f['label'];
            }
            if ($f['required'] && $f['type'] === 'table') {
                foreach (($value ?? []) as $index => $row) {
                    foreach ($f['columns'] as $column) {
                        if (blank($row[$column] ?? null)) {
                            $missing[] = $f['label'].' / '.($index + 1).' / '.$column;
                        }
                    }
                }
            }
        }
        array_walk_recursive($clean, function ($value) use (&$missing) {
            if (is_string($value)) {
                preg_match_all('/\[BRAK DANYCH:\s*([^\]]+)\]/iu', $value, $matches);
                $missing = array_merge($missing, $matches[1]);
            }
        });

        return ['payload' => $clean, 'missing' => array_values(array_unique($missing))];
    }
}
