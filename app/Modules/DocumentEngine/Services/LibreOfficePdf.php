<?php

namespace App\Modules\DocumentEngine\Services;

use Symfony\Component\Process\Process;

class LibreOfficePdf
{
    public function convert(string $docx, string $directory): string
    {
        $profile = $directory.'/lo-profile';
        $uri = 'file:///'.ltrim(str_replace('\\', '/', $profile), '/');
        $process = new Process([config('document-engine.libreoffice'), '-env:UserInstallation='.$uri,
            '--headless', '--nologo', '--nodefault', '--norestore', '--convert-to', 'pdf:writer_pdf_Export', '--outdir', $directory, $docx],
            $directory, ['HOME' => $directory]);
        $process->setTimeout(config('document-engine.timeout', 60));
        $process->mustRun();
        $path = $directory.'/'.pathinfo($docx, PATHINFO_FILENAME).'.pdf';
        if (! is_file($path) || filesize($path) < 100 || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new \RuntimeException('Nie powstał prawidłowy PDF.');
        }

        return $path;
    }
}
