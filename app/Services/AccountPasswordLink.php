<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Password;

class AccountPasswordLink
{
    public function for(User $user): string
    {
        return route('password.reset', [
            'token' => Password::broker()->createToken($user),
            'email' => $user->getEmailForPasswordReset(),
        ]);
    }
}
