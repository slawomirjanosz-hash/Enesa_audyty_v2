<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Password;

class AccountPasswordLink
{
    public function for(User $user): string
    {
        return $this->url($user, Password::broker()->createToken($user));
    }

    public function url(User $user, string $token): string
    {
        // The destination is installation configuration, never a request Host
        // or forwarded-host header supplied by a caller.
        return rtrim(config('app.canonical_url') ?: config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ], false);
    }
}
