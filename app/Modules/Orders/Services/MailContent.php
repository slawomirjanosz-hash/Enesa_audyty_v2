<?php

namespace App\Modules\Orders\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

class MailContent
{
    public const VERSION = 1;

    public function header(string $value): string
    {
        if (! preg_match('/=\?[^?\s]+\?[bq]\?.*?\?=/is', $value)) {
            return $value;
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return is_string($decoded) && $decoded !== '' && mb_check_encoding($decoded, 'UTF-8') ? $decoded : $value;
    }

    public function rawSubject(?string $headers): ?string
    {
        if ($headers !== null && preg_match('/^Subject:[ \t]*(.*(?:\r?\n[ \t]+.*)*)/im', $headers, $match)) {
            return trim(preg_replace('/\r?\n[ \t]+/', ' ', $match[1]));
        }

        return null;
    }

    public function body(?string $plain, ?string $html): string
    {
        // The MIME library already decodes transfer encoding and charset.
        // Never guess base64/quoted-printable from ordinary message text.
        if ($plain !== null && trim($plain) !== '') {
            return str_replace(["\r\n", "\r"], "\n", $plain);
        }
        if (! filled($html)) {
            return '';
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $root = $document->getElementsByTagName('body')->item(0) ?? $document;
            $text = $this->text($root);
            $text = str_replace("\u{00A0}", ' ', $text);
            $text = preg_replace('/[ \t]+\n/u', "\n", $text);
            $text = preg_replace('/\n[ \t]+/u', "\n", $text);

            return trim(preg_replace('/\n{3,}/u', "\n\n", $text));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function text(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return preg_replace('/[\r\n\t ]+/u', ' ', $node->nodeValue ?? '');
        }
        if (! $node instanceof DOMElement && ! $node instanceof DOMDocument) {
            return '';
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, ['head', 'script', 'style', 'template', 'noscript'], true)) {
            return '';
        }
        if ($node instanceof DOMElement && ($node->hasAttribute('hidden') || preg_match('/display\s*:\s*none|visibility\s*:\s*hidden/i', $node->getAttribute('style')))) {
            return '';
        }
        if ($tag === 'br') {
            return "\n";
        }
        if ($tag === 'img' && $node instanceof DOMElement) {
            return $node->getAttribute('alt');
        }
        $value = '';
        foreach ($node->childNodes as $child) {
            $value .= $this->text($child);
        }
        if ($tag === 'a' && $node instanceof DOMElement) {
            $href = trim($node->getAttribute('href'));
            if (preg_match('~^(https?://|mailto:)~i', $href) && trim($value) !== $href) {
                return $value.' ('.$href.')';
            }
        }
        if ($tag === 'li') {
            return "\n• ".trim($value)."\n";
        }
        if (in_array($tag, ['td', 'th'], true)) {
            return trim($value)."\t";
        }
        if (in_array($tag, ['p', 'div', 'section', 'article', 'blockquote', 'tr', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'table'], true)) {
            return "\n".trim($value)."\n";
        }

        return $value;
    }
}
