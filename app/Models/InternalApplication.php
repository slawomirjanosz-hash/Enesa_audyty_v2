<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InternalApplication extends Model
{
    protected $fillable = ['name', 'original_filename', 'html_content', 'size'];

    protected $hidden = ['html_content'];

    public static function canManage(?User $user): bool
    {
        return $user && ! $user->hasFullReadOnlyAccess()
            && ($user->hasRole('superadmin') || $user->canAny(['system.full_access', 'settings.company.manage']));
    }
}
