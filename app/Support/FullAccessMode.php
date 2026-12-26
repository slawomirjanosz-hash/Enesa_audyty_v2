<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class FullAccessMode
{
    public static function validate(array $permissions): void
    {
        if (in_array('system.full_access', $permissions, true) && in_array('system.full_read_only', $permissions, true)) {
            throw ValidationException::withMessages(['permissions' => 'Wybierz jeden tryb: pełny dostęp operacyjny albo pełny dostęp tylko do odczytu. Nie można włączyć obu jednocześnie.']);
        }
    }
}
