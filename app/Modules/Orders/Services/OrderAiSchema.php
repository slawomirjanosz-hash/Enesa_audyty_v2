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
            'document_requested' => ['type' => 'boolean'],
        ]);
    }

    public static function draft(): array
    {
        return self::object([
            'kind' => ['type' => 'string', 'enum' => ['document', 'unsupported']],
            'title' => ['type' => 'string'], 'summary' => ['type' => 'string'], 'content' => ['type' => ['string', 'null']],
            'missing_fields' => self::strings(), 'recommended_actions' => self::strings(),
            'email_subject' => ['type' => ['string', 'null']], 'email_body' => ['type' => ['string', 'null']],
        ]);
    }
}
