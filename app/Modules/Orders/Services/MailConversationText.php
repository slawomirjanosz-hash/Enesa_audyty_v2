<?php

namespace App\Modules\Orders\Services;

class MailConversationText
{
    public function extract(string $body, string $subject = ''): string
    {
        $text = $this->normalize($body);
        $lines = explode("\n", $text);
        $forwarded = preg_match('/^(?:fw|fwd|pd|przek):/iu', trim($subject))
            || preg_match('/(?:forwarded message|wiadomość przekazana|przekazana wiadomość|początek przekazywanej)/iu', $text);
        if (! $forwarded) {
            foreach ($lines as $index => $line) {
                $length = $this->quoteHeaderLength($lines, $index);
                if (! $length) {
                    continue;
                }
                $tail = array_slice($lines, $index + $length);
                if ($this->hasInlineAnswers($tail)) {
                    // Keep the questions beside inline answers; removing them could change their meaning.
                    array_splice($lines, $index, $length);
                } else {
                    $lines = array_slice($lines, 0, $index);
                }
                break;
            }
        }
        $lines = $this->withoutSignature($lines);
        // A trailing contact block is a footer only when it has multiple independent signals.
        for ($i = max(0, count($lines) - 24); $i < count($lines); $i++) {
            if ($lines[$i] !== '' || trim(implode("\n", array_slice($lines, 0, $i))) === '') {
                continue;
            }
            $prefix = implode("\n", array_slice($lines, 0, $i));
            $tail = array_slice($lines, $i + 1);
            if ($this->contactScore($tail) >= 2 && ! $this->explicitData($prefix)
                && ! $this->hasSubstantiveTail($tail)) {
                $lines = array_slice($lines, 0, $i);
                break;
            }
        }

        return $this->normalize(implode("\n", $lines));
    }

    private function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\u{200B}", "\u{FEFF}"], ["\n", "\n", ' ', '', ''], $text);
        $lines = array_map(fn ($line) => trim(preg_replace('/[\t ]+/u', ' ', $line)), explode("\n", $text));

        return trim(preg_replace('/\n{3,}/u', "\n\n", implode("\n", $lines)));
    }

    private function quoteHeaderLength(array $lines, int $index): int
    {
        $line = $lines[$index];
        if (preg_match('/^-{2,}\s*(?:Original Message|Wiadomość oryginalna|Oryginalna wiadomość)\s*-{2,}$/iu', $line)) {
            return 1;
        }
        if (preg_match('/^(?:On\b.*wrote:|(?:W dniu|Dnia)\b.*napisa[łl](?:a|\(a\))?:)$/iu', $line)) {
            return 1;
        }
        // Gmail can wrap the attribution over a few lines.
        if (preg_match('/^(?:On|W dniu|Dnia)\b/iu', $line)) {
            for ($length = 2; $length <= 4 && $index + $length <= count($lines); $length++) {
                if (preg_match('/(?:wrote:|napisa[łl](?:a|\(a\))?:)$/iu', implode(' ', array_slice($lines, $index, $length)))) {
                    return $length;
                }
            }
        }
        if (preg_match('/^(?:From|Od):/iu', $line)) {
            $headers = implode("\n", array_slice($lines, $index, 10));
            if (preg_match('/^(?:To|Do):/imu', $headers) && preg_match('/^(?:Subject|Temat):/imu', $headers)
                && preg_match('/^(?:Sent|Date|Data|Wysłano|Wysłane):/imu', $headers)) {
                return 1;
            }
        }

        return 0;
    }

    private function hasInlineAnswers(array $tail): bool
    {
        $seenQuote = false;
        foreach ($tail as $line) {
            if (str_starts_with($line, '>')) {
                $seenQuote = true;

                continue;
            }
            if (($seenQuote && $line !== '' && ! $this->signatureLine($line) && $this->contactScore([$line]) === 0)
                || preg_match('/^(?:Odpowiedź|Odpowiadam|ODP)\s*:/iu', $line)) {
                return true;
            }
        }

        return false;
    }

    private function signatureLine(string $line): bool
    {
        return (bool) preg_match('/^(?:(?:Z poważaniem|Z wyrazami szacunku|(?:Serdecznie )?Pozdrawiam|Best regards|Kind regards|Regards|Yours sincerely)[,.! ]*|--|(?:Sent from|Wysłano z|Wysłane z|Wysłano przy użyciu).*(?:iPhone|iPad|Android|Outlook|Windows|Gmail).*)$/iu', $line);
    }

    private function withoutSignature(array $lines): array
    {
        foreach ($lines as $index => $line) {
            $disclaimer = preg_match('/^(?:Niniejsza (?:wiadomość|korespondencja)|Ta wiadomość.*(?:poufn|adresat)|This (?:message|e-?mail).*confidential|Jeżeli nie (?:jesteś|są Państwo) adresatem|Informacje zawarte.*poufn|Administratorem.*danych|Klauzula poufności|Please consider the environment|Proszę rozważyć.*druk)/iu', $line);
            if (! $this->signatureLine($line) && ! $disclaimer) {
                continue;
            }
            $prefix = implode("\n", array_slice($lines, 0, $index));
            if ($disclaimer && ($prefix === '' || preg_match('/(?:przeanalizuj|przeanalizować|analizę|oceń|ocenę|treść).{0,80}(?:klauzul|poufnoś)/iu', $prefix))) {
                continue;
            }
            $tail = array_slice($lines, $index + 1);
            foreach ($tail as $offset => $candidate) {
                if ($this->substantiveLine($candidate)) {
                    // A postscript or data after a sign-off is still part of the client's answer.
                    return [...array_slice($lines, 0, $index), '', ...array_slice($tail, $offset)];
                }
            }

            return array_slice($lines, 0, $index);
        }

        return $lines;
    }

    private function contactScore(array $lines): int
    {
        $text = implode("\n", $lines);
        $score = 0;
        $score += preg_match('/\bNIP\s*[:\-]?\s*\d[\d \-]{5,}/iu', $text) ? 1 : 0;
        $score += preg_match('/\bREGON\s*[:\-]?\s*\d[\d \-]{5,}/iu', $text) ? 1 : 0;
        $score += preg_match('/\bKRS\s*[:\-]?\s*\d[\d \-]{5,}/iu', $text) ? 1 : 0;
        $score += preg_match('/^(?:(?:tel(?:efon)?|kom|mobile|phone|fax)\.?\s*[:.]?\s*)?(?:\+|00)?\d[\d ()\-]{6,}$/imu', $text) ? 1 : 0;
        $score += preg_match('/^(?:(?:e-?mail|email|@)\s*[:.]?\s*)?[\w.+\-]+@[\w.\-]+\.[a-z]{2,}(?:\s*\(mailto:[^)]+\))?$/imu', $text) ? 1 : 0;
        $score += preg_match('~^(?:www\.[^\s/]+/?|https?://[^\s/]+/?)(?:\s*\(https?://[^)]+\))?$~imu', $text) ? 1 : 0;

        return $score;
    }

    private function explicitData(string $prefix): bool
    {
        return (bool) preg_match('/(?:dane\s+(?:do (?:umowy|pisma|faktury)|stron|firmy|spółki|kupującego|sprzedającego)|dane.{0,60}(?:poniżej|następujące)|proszę.{0,50}(?:użyć|wykorzystać|wpisać).{0,50}(?:dane|stopk|NIP)|(?:kupujący|sprzedający|strona)\s*:)/iu', mb_substr($prefix, -800));
    }

    private function substantiveLine(string $line): bool
    {
        if (preg_match('/^Proszę (?:nie drukować|usunąć (?:tę |niniejszą )?wiadomość|poinformować nadawcę)/iu', $line)) {
            return false;
        }

        return (bool) preg_match('/^(?:P\.?\s*S\.?\s*[:.,\-]|Uzupełnienie\b|Dopisek\b|Jeszcze\b|Proszę\b|Dane\s+(?:do|kupującego|sprzedającego|stron)|Cena\b|Kwota\b|Rachunek\b|IBAN\b|VIN\b|Termin\b|PESEL\b|NIP\s+(?:kupującego|sprzedającego|strony)|REGON\s+(?:kupującego|sprzedającego|strony))/iu', $line);
    }

    private function hasSubstantiveTail(array $tail): bool
    {
        foreach ($tail as $line) {
            if ($this->substantiveLine($line) || mb_strlen($line) > 180) {
                return true;
            }
        }

        return false;
    }
}
