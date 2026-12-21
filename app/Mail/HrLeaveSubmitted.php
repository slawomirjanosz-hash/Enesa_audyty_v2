<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class HrLeaveSubmitted extends Mailable
{
    public function __construct(public int $leaveId, public bool $canApprove = true) {}

    public function build()
    {
        return $this->subject($this->canApprove ? 'Nowy wniosek urlopowy do rozpatrzenia' : 'Informacja o złożeniu wniosku urlopowego')->view('emails.hr-leave-submitted');
    }
}
