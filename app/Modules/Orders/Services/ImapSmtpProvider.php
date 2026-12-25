<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\OrderMailbox as Mailbox;
use App\Modules\Orders\Models\OrderMessage as MailMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Webklex\PHPIMAP\ClientManager;

class ImapSmtpProvider implements MailProvider
{
    private function guard(): void
    {
        if (! config('orders.real_mail')) {
            throw new \RuntimeException('Real mail disabled');
        }
    }

    private function client(Mailbox $box)
    {
        $this->guard();

        return (new ClientManager(['decoding' => ['options' => ['header' => 'iconv']]]))->make(['host' => $box->imap_host, 'port' => $box->imap_port, 'encryption' => $box->imap_encryption === 'none' ? false : $box->imap_encryption, 'validate_cert' => true, 'username' => $box->username, 'password' => $box->password, 'protocol' => 'imap', 'timeout' => 25, 'options' => ['debug' => false]]);
    }

    public function testIncoming(Mailbox $box): void
    {
        $c = $this->client($box);
        try {
            $c->connect();
            $c->getFolder('INBOX');
        } finally {
            $c->disconnect();
        }
    }

    public function receive(Mailbox $box): iterable
    {
        if (! $box->import_from) {
            return;
        }
        $senders = $box->sender_filter_enabled ? $box->senderRules()->where('enabled', true)->pluck('sender_email')->all() : [null];
        if (! $senders) {
            return;
        }
        $c = $this->client($box);
        try {
            $c->connect();
            $folder = $c->getFolder('INBOX');
            foreach ($senders as $senderFilter) {
                $query = $folder->messages()->all()->leaveUnread()->setFetchBody(false)->whereSince($box->import_from);
                if ($box->import_until) {
                    $query->whereBefore($box->import_until->copy()->addDay());
                }
                if ($senderFilter !== null) {
                    $query->from($senderFilter);
                }
                foreach ($query->get() as $mail) {
                    $address = $mail->getFrom()->first()?->mail;
                    if (! $address || ! app(OrderInbox::class)->accepted($box, $address)) {
                        continue;
                    }
                    $id = trim((string) $mail->getMessageId(), "<> \t\r\n");
                    $existing = $id ? MailMessage::where('mailbox_id', $box->id)->where('message_id', $id)->first() : null;
                    if ($existing && ($existing->mail_content['version'] ?? 0) >= MailContent::VERSION) {
                        continue;
                    }
                    $mail->parseBody();
                    $from = $mail->getFrom()->first();
                    $date = $mail->getDate()->toDate();
                    $text = $mail->getTextBody();
                    $html = $mail->getHTMLBody();
                    $content = app(MailContent::class);
                    $body = $content->body($text, $html);
                    $refs = (string) $mail->getReferences().' '.(string) $mail->getInReplyTo();
                    $raw = (string) $mail->getHeader()->raw;
                    // Unfold RFC headers; References values may be split across multiple lines.
                    $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $raw);
                    preg_match_all('/^(?:References|In-Reply-To):([^\r\n]*)/im', $unfolded, $referenceHeaders);
                    $refs = implode(' ', $referenceHeaders[1]);
                    $attachments = [];
                    foreach ($mail->getAttachments() as $a) {
                        if (strlen($a->content) > 25 * 1024 * 1024) {
                            throw new \RuntimeException('Attachment too large');
                        } $attachments[] = ['name' => mb_substr(basename(str_replace('\\', '/', $content->header($a->name ?: 'zalacznik'))), 0, 240), 'content' => $a->content];
                    }
                    yield ['source_key' => $existing?->source_key ?? hash('sha256', $id ? 'id:'.$id : 'raw:'.$raw.($text ?: strip_tags($html ?: ''))), 'message_id' => $id ?: null, 'references' => trim($refs), 'sender' => $from->mail, 'recipient' => $box->email, 'subject' => mb_substr($content->header($content->rawSubject($raw) ?? (string) $mail->getSubject()), 0, 255), 'body' => $body, 'raw_headers' => $raw, 'text_body' => $text, 'html_body' => $html, 'received_at' => $date, 'attachments' => $attachments];
                }
            }
        } finally {
            $c->disconnect();
        }
    }

    private function transport(Mailbox $box): EsmtpTransport
    {
        $this->guard();
        $t = new EsmtpTransport($box->smtp_host, $box->smtp_port, $box->smtp_encryption === 'ssl');
        $t->setUsername($box->username ?? '');
        $t->setPassword($box->password ?? '');
        $t->setAutoTls($box->smtp_encryption !== 'none');
        if ($box->smtp_encryption === 'tls') {
            $t->setRequireTls(true);
        }
        $t->getStream()->setTimeout(25);

        return $t;
    }

    public function testOutgoing(Mailbox $box): void
    {
        $t = $this->transport($box);
        try {
            $t->start();
        } finally {
            $t->stop();
        }
    }

    public function send(Mailbox $box, MailMessage $message): void
    {
        $t = $this->transport($box);
        $email = (new Email)->from($box->email)->to($message->recipient)->subject($message->subject)->text($message->body);
        foreach (app(OrderDocumentAttachments::class)->files($message) as $file) {
            $email->attach($file['bytes'], $file['name'], 'application/pdf');
        }
        $email->getHeaders()->addIdHeader('Message-ID', $message->message_id);
        preg_match_all('/<([^<>]+)>/', $message->references ?? '', $ids);
        if ($ids[1]) {
            $email->getHeaders()->addIdHeader('In-Reply-To', end($ids[1]));
            $email->getHeaders()->addIdHeader('References', $ids[1]);
        }
        try {
            $t->send($email);
        } finally {
            $t->stop();
        }
    }
}
