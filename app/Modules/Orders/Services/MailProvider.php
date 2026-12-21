<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\OrderMailbox as Mailbox;
use App\Modules\Orders\Models\OrderMessage as MailMessage;

interface MailProvider
{
    public function receive(Mailbox $box): iterable;

    public function testIncoming(Mailbox $box): void;

    public function testOutgoing(Mailbox $box): void;

    public function send(Mailbox $box, MailMessage $message): void;
}
