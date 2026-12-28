<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;

class UserAccountCreated extends Mailable
{
    public function headers(): Headers
    {
        return new Headers(text: ['X-App-Private-Auth-Link' => '1']);
    }

    public function __construct(
        public string $userName,
        public string $login,
        public string $passwordSetupUrl,
        public string $companyName,
        public string $loginUrl,
        public bool $passwordChanged = false,
    ) {}

    public function build()
    {
        return $this->subject(($this->passwordChanged ? 'Zmieniono hasło — ' : 'Utworzono konto — ').$this->companyName)
            ->view('emails.user-account-created');
    }
}
