<?php

use App\Rules\SafeDocumentUpload;
use Illuminate\Http\UploadedFile;

function documentUploadErrors(string $name, string $contents): array
{
    $file = UploadedFile::fake()->createWithContent($name, $contents);
    $errors = [];
    (new SafeDocumentUpload)->validate('file', $file, function ($message) use (&$errors) {
        $errors[] = $message;
    });

    return $errors;
}

test('engineering and unknown document formats do not depend on a MIME allowlist', function (string $extension) {
    expect(documentUploadErrors('Projekt.'.$extension, 'AC1027 sample model'))->toBe([]);
})->with(['dwg', 'dxf', 'dxs', 'nwd', 'nwc', 'nwf', 'ifc', 'rvt', 'rfa', 'step', 'stp', 'igs', 'sldprt', 'e57', 'las', 'bin', 'customproject', 'pdf', 'doc', 'xlsx', 'pptx', '7z', 'rar']);

test('executables scripts misleading filenames and disguised executable contents are rejected', function (string $name, string $content) {
    expect(documentUploadErrors($name, $content))->not->toBeEmpty();
})->with([
    ['program.EXE', 'payload'], ['rysunek.exe.pdf', 'payload'], ['projekt.php.dwg', 'payload'],
    ['polecenie.ps1', 'payload'], ['link.lnk', 'payload'], ['makra.docm', 'payload'],
    ['.htaccess', 'payload'], ['plik.dwg.', 'payload'], ['plik.dwg:exe', 'payload'],
    ['rysunek.dwg', "MZ\x00\x00payload"], ['model.nwd', "\x7fELFpayload"],
    ['rysunek.pdf', '<?php echo 1;'], ['dane.txt', '#!/bin/sh'], ['strona.svg', '<svg><script>alert(1)</script></svg>'],
    ['bad.dwg', 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE'],
]);

test('ZIP containers preserve CAD and Office files but block unsafe entries', function () {
    foreach ([
        [['model.dwg', 'AC1027 model'], ['folder/model.ifc', 'IFC model']],
        [['[Content_Types].xml', '<Types/>'], ['_rels/.rels', '<Relationships/>'], ['word/document.xml', '<document/>']],
        [['setup.exe', 'payload']], [['folder/model.php.pdf', 'payload']],
        [['word/vbaProject.bin', 'macro']], [['../escape.dwg', 'model']],
    ] as $index => $entries) {
        $path = tempnam(sys_get_temp_dir(), 'upload-zip-');
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($entries as [$name, $contents]) {
                $zip->addFromString($name, $contents);
            }
            $zip->close();
            $errors = documentUploadErrors('dokument.zip', file_get_contents($path));
            expect($errors === [])->toBe($index < 2);
        } finally {
            unlink($path);
        }
    }
});
