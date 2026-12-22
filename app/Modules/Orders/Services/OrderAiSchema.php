<?php

namespace App\Modules\Orders\Services;

class OrderAiSchema
{
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    private static function strings(): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string']];
    }

    public static function analysis(): array
    {
        return self::object([
            'summary' => ['type' => 'string'], 'missing_fields' => self::strings(), 'warnings' => self::strings(),
            'email_subject' => ['type' => ['string', 'null']], 'email_body' => ['type' => ['string', 'null']],
            'next_steps' => ['type' => 'array', 'items' => self::object(['action' => ['type' => 'string'], 'reason' => ['type' => 'string']])],
            'tasks' => ['type' => 'array', 'items' => self::object(['title' => ['type' => 'string'], 'description' => ['type' => 'string'], 'due_date' => ['type' => ['string', 'null']], 'document_requested' => ['type' => 'boolean']])],
        ]);
    }

    public static function draft(): array
    {
        $layout = self::object([
            'type' => ['type' => 'string', 'enum' => ['letter', 'agreement', 'other']],
            'date_line' => ['type' => ['string', 'null']], 'sender_lines' => self::strings(), 'addressee_lines' => self::strings(),
            'reference_lines' => self::strings(), 'salutation' => ['type' => ['string', 'null']],
            'parties' => ['type' => 'array', 'items' => self::object(['role' => ['type' => 'string'], 'lines' => self::strings()])],
            'sections' => ['type' => 'array', 'items' => self::object(['heading' => ['type' => ['string', 'null']], 'paragraphs' => self::strings()])],
            'signature_lines' => self::strings(),
        ]);
        $layout['type'] = ['object', 'null'];

        return self::object([
            'kind' => ['type' => 'string', 'enum' => ['document', 'unsupported']],
            'title' => ['type' => 'string'], 'summary' => ['type' => 'string'], 'content' => ['type' => ['string', 'null']],
            'missing_fields' => self::strings(), 'recommended_actions' => self::strings(),
            'email_subject' => ['type' => ['string', 'null']], 'email_body' => ['type' => ['string', 'null']],
            'document_layout' => $layout,
        ]);
    }
}
