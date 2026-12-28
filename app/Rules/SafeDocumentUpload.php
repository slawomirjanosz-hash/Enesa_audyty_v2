<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use ZipArchive;

/** General attachments are private downloads, never executable application assets. */
class SafeDocumentUpload implements ValidationRule
{
    public function validateAttachment(string $name, string $contents): void
    {
        $path = tempnam(sys_get_temp_dir(), 'attachment-check-');
        if ($path === false) {
            throw new \RuntimeException('ATTACHMENT_CHECK_UNAVAILABLE');
        }
        try {
            chmod($path, 0600);
            if (file_put_contents($path, $contents) !== strlen($contents)) {
                throw new \RuntimeException('ATTACHMENT_CHECK_FAILED');
            }
            Validator::make(['file' => new UploadedFile($path, $name, null, null, true)], [
                'file' => ['required', 'file', 'max:25600', $this],
            ])->validate();
        } finally {
            @unlink($path);
        }
    }

    private const BLOCKED_EXTENSIONS = [
        'exe', 'dll', 'com', 'scr', 'pif', 'cpl', 'msi', 'msp', 'mst', 'msix', 'appx', 'appxbundle', 'msixbundle',
        'bat', 'cmd', 'ps1', 'psm1', 'psd1', 'vbs', 'vbe', 'wsf', 'wsh', 'js', 'jse', 'mjs', 'cjs', 'hta',
        'lnk', 'url', 'reg', 'inf', 'application', 'gadget', 'jar', 'jnlp', 'class',
        'sh', 'bash', 'zsh', 'ksh', 'csh', 'fish', 'run', 'command', 'desktop', 'app', 'apk', 'aab', 'ipa', 'deb', 'rpm',
        'py', 'pyw', 'pl', 'pm', 'rb', 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar',
        'asp', 'aspx', 'asa', 'asax', 'jsp', 'jspx', 'cgi', 'shtml', 'html', 'htm', 'xhtml', 'htaccess', 'htpasswd',
        'lsp', 'fas', 'vlx', 'arx', 'dbx', 'dvb', 'docm', 'dotm', 'xlsm', 'xlam', 'pptm', 'ppam',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return; // Laravel's file rule reports upload failures.
        }

        $head = file_get_contents($value->getPathname(), false, null, 0, 8192);
        if (! $this->safeName($value->getClientOriginalName()) || $head === false || $this->dangerousContent($head)) {
            $fail('Plik ma niebezpieczny typ, podejrzaną nazwę lub zawartość. Nie można go dodać jako dokumentu.');

            return;
        }

        // Inspect ZIP entry names without extracting or decompressing file contents.
        // This also covers Office/BIM formats that use ZIP containers.
        if (str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06")) {
            $zip = new ZipArchive;
            if ($zip->open($value->getPathname()) !== true) {
                $fail('Nie można sprawdzić zawartości archiwum.');

                return;
            }
            try {
                $total = 0;
                if ($zip->numFiles > 10000) {
                    $fail('Archiwum zawiera zbyt wiele plików.');

                    return;
                }
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->statIndex($i);
                    if ($entry === false) {
                        $fail('Nie można sprawdzić zawartości archiwum.');

                        return;
                    }
                    $name = str_replace('\\', '/', $entry['name']);
                    $total += $entry['size'];
                    if (str_starts_with($name, '/') || in_array('..', explode('/', $name), true)
                        || (! str_ends_with($name, '/') && ! $this->safeName(basename($name), true))
                        || strtolower(basename($name)) === 'vbaproject.bin'
                        || ($entry['encryption_method'] ?? 0) !== 0 || $total > 1073741824) {
                        $fail('Archiwum zawiera niebezpieczne, zaszyfrowane lub podejrzane pliki.');

                        return;
                    }
                }
            } finally {
                $zip->close();
            }
        }
    }

    private function safeName(string $name, bool $archiveEntry = false): bool
    {
        if ($name === '' || strlen($name) > 255 || preg_match('//u', $name) !== 1 || $name !== trim($name)
            || str_ends_with($name, '.') || (! $archiveEntry && str_starts_with($name, '.'))
            || preg_match('/[\x00-\x1f\x7f<>:"|?*\\\\\/]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name)) {
            return false;
        }

        // Check every suffix, including disguised double extensions such as file.exe.pdf.
        $parts = explode('.', strtolower($name));
        array_shift($parts);

        return ! array_intersect($parts, self::BLOCKED_EXTENSIONS);
    }

    private function dangerousContent(string $head): bool
    {
        foreach (['MZ', "\x7fELF", "\xfe\xed\xfa\xce", "\xce\xfa\xed\xfe", "\xfe\xed\xfa\xcf", "\xcf\xfa\xed\xfe", "\xca\xfe\xba\xbe"] as $magic) {
            if (str_starts_with($head, $magic)) {
                return true;
            }
        }

        return (bool) preg_match('/<\?(?:php\b|=)|<script\b|^#!|^\s*\[InternetShortcut\]/im', $head)
            || str_contains($head, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE');
    }
}
