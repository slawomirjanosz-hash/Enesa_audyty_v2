<?php

namespace App\Support;

class WebAddress
{
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $value = trim($value);
        if ($value !== '' && ! preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
            return 'https://'.ltrim($value, '/');
        }

        return $value;
    }
}
