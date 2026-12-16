<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InternalApplication extends Model
{
    protected $fillable = ['name', 'original_filename', 'html_content', 'size'];

    protected $hidden = ['html_content'];

    public static function canView(?User $user): bool
    {
        return self::isStaff($user) && ($user->hasAnyRole(['superadmin', 'admin'])
            || $user->getAllPermissions()->pluck('name')->intersect(['internal_applications.view', 'internal_applications.manage'])->isNotEmpty());
    }

    public static function canManage(?User $user): bool
    {
        return self::isStaff($user) && ! $user->hasFullReadOnlyAccess()
            && ($user->hasAnyRole(['superadmin', 'admin'])
                || $user->getAllPermissions()->contains('name', 'internal_applications.manage'));
    }

    private static function isStaff(?User $user): bool
    {
        return $user && ! $user->hasAnyRole(['client_admin', 'client_user']) && $user->getRoleNames()->isNotEmpty();
    }
}
