<?php

namespace App\Modules\DocumentEngine\Services;

use App\Modules\DocumentEngine\Models\DocumentTemplate;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

class DefaultTemplates
{
    public function install(): void
    {
        foreach (['letter' => 'Pismo kancelarii', 'agreement' => 'Umowa lub oświadczenie'] as $key => $name) {
            $template = DocumentTemplate::firstOrCreate(['key' => 'legal-'.$key], ['name' => $name]);
            if ($template->versions()->exists()) {
                continue;
            }
            $path = tempnam(sys_get_temp_dir(), 'legal-template-');
            try {
                $this->build($key, $path);
                app(DocxTemplates::class)->publish($template, $path, $this->fields(), 0, 'Szablon początkowy. Edytuj w Wordzie i dodaj kolejną wersję.');
            } finally {
                @unlink($path);
            }
        }
    }

    public function fields(): array
    {
        return [
            ['name' => 'date', 'label' => 'Miejsce i data', 'type' => 'section', 'required' => false],
            ['name' => 'sender', 'label' => 'Dane nadawcy', 'type' => 'paragraphs', 'required' => false],
            ['name' => 'addressee', 'label' => 'Dane adresata', 'type' => 'paragraphs', 'required' => false],
            ['name' => 'reference', 'label' => 'Oznaczenie sprawy', 'type' => 'paragraphs', 'required' => false],
            ['name' => 'title', 'label' => 'Tytuł dokumentu', 'type' => 'text', 'required' => true],
            ['name' => 'parties', 'label' => 'Strony i ich dane', 'type' => 'paragraphs', 'required' => false],
            ['name' => 'salutation', 'label' => 'Zwrot do adresata', 'type' => 'section', 'required' => false],
            ['name' => 'body', 'label' => 'Treść dokumentu', 'type' => 'paragraphs', 'required' => true],
            ['name' => 'signatures', 'label' => 'Podpisy', 'type' => 'paragraphs', 'required' => false],
        ];
    }

    public function build(string $type, string $path): void
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $word->setDefaultParagraphStyle(['spaceAfter' => 120, 'lineHeight' => 1.5, 'widowControl' => true]);
        $font = ['name' => 'Times New Roman', 'size' => 12, 'color' => '000000', 'lang' => 'pl-PL'];
        $section = $word->addSection(['paperSize' => 'A4', 'marginTop' => 1417, 'marginBottom' => 1417, 'marginLeft' => 1417, 'marginRight' => 1417]);
        $section->addHeader()->addText('', $font, ['spaceAfter' => 0]);
        $section->addFooter()->addPreserveText('Strona {PAGE} z {NUMPAGES}', $font, ['alignment' => 'center', 'spaceAfter' => 0]);
        $block = function ($name, array $style = []) use ($section, $font) {
            $section->addText('$'.'{'.$name.'}', $font, ['spaceAfter' => 0]);
            $section->addText('$'.'{'.$name.'.text}', $font, $style);
            $section->addText('$'.'{/'.$name.'}', $font, ['spaceAfter' => 0]);
        };
        $block('date', ['alignment' => 'right', 'spaceAfter' => 240]);
        $block('sender', ['spaceAfter' => 0, 'lineHeight' => 1.15]);
        $block('addressee', ['indentation' => ['left' => 4536], 'spaceAfter' => 0, 'lineHeight' => 1.15]);
        $block('reference', ['spaceAfter' => 120]);
        $section->addText('$'.'{title}', $font + ['bold' => true], ['alignment' => 'center', 'spaceBefore' => 240, 'spaceAfter' => 240, 'keepNext' => true]);
        $block('parties', ['spaceAfter' => 120]);
        $block('salutation', ['spaceAfter' => 120]);
        $block('body', ['alignment' => 'both', 'spaceAfter' => 120, 'lineHeight' => 1.5, 'widowControl' => true]);
        $block('signatures', ['alignment' => 'right', 'spaceBefore' => 900, 'spaceAfter' => 0, 'keepLines' => true]);
        IOFactory::createWriter($word, 'Word2007')->save($path);
    }
}
