<?php

namespace App\Modules\Orders\Services;

use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

class OrderDraftDocument
{
    public static function plainText(array $data): string
    {
        $layout = $data['document_layout'] ?? null;
        if (! $layout) {
            return $data['content'] ?? '';
        }
        $lines = [$layout['date_line'] ?? '', implode("\n", $layout['sender_lines']), implode("\n", $layout['addressee_lines']),
            implode("\n", $layout['reference_lines']), $data['title']];
        foreach ($layout['parties'] as $party) {
            $lines[] = $party['role']."\n".implode("\n", $party['lines']);
        }
        $lines[] = $layout['salutation'] ?? '';
        foreach ($layout['sections'] as $section) {
            $lines[] = trim(($section['heading'] ?? '')."\n".implode("\n\n", $section['paragraphs']));
        }
        $lines[] = implode("\n", $layout['signature_lines']);

        return implode("\n\n", array_filter($lines, fn ($line) => trim($line) !== ''));
    }

    public function render(array $data): string
    {
        Settings::setOutputEscapingEnabled(true);
        $word = new PhpWord;
        $word->setDefaultFontName('Times New Roman');
        $word->setDefaultFontSize(12);
        $font = ['name' => 'Times New Roman', 'size' => 12, 'color' => '000000', 'lang' => 'pl-PL'];
        $body = ['alignment' => Jc::BOTH, 'lineHeight' => 1.5, 'spaceBefore' => 0, 'spaceAfter' => 120, 'widowControl' => true];
        $word->addFontStyle('LegalText', $font);
        $word->addFontStyle('LegalBold', $font + ['bold' => true]);
        $word->setDefaultParagraphStyle($body);
        $word->addParagraphStyle('LegalBody', $body);
        $word->addParagraphStyle('LegalTitle', array_replace($body, ['alignment' => Jc::CENTER, 'spaceBefore' => 240, 'spaceAfter' => 240, 'keepNext' => true]));
        $word->addParagraphStyle('LegalHeading', array_replace($body, ['alignment' => Jc::LEFT, 'spaceBefore' => 180, 'keepNext' => true]));
        $word->addParagraphStyle('LegalAddress', array_replace($body, ['alignment' => Jc::LEFT, 'lineHeight' => 1.15, 'spaceAfter' => 0]));
        $section = $word->addSection(['paperSize' => 'A4', 'marginTop' => 1417, 'marginBottom' => 1417, 'marginLeft' => 1417, 'marginRight' => 1417, 'headerHeight' => 600, 'footerHeight' => 600]);
        $section->addHeader()->addText('PROJEKT ROBOCZY — DO WERYFIKACJI', $font, ['alignment' => Jc::RIGHT, 'spaceAfter' => 0]);
        $section->addFooter()->addPreserveText('Strona {PAGE} z {NUMPAGES}', $font, ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
        $layout = $data['document_layout'] ?? null;
        if ($layout) {
            if ($layout['date_line']) {
                $section->addText($layout['date_line'], 'LegalText', array_replace($body, ['alignment' => Jc::RIGHT, 'spaceAfter' => 240]));
            }
            $this->address($section, $layout['sender_lines'], false);
            $this->address($section, $layout['addressee_lines'], true);
            foreach ($layout['reference_lines'] as $reference) {
                $section->addText($reference, 'LegalText', 'LegalAddress');
            }
        }
        $section->addText($data['title'], 'LegalBold', 'LegalTitle');
        if ($layout) {
            foreach ($layout['parties'] as $party) {
                $section->addText($party['role'], 'LegalBold', 'LegalHeading');
                $this->address($section, $party['lines'], false);
            }
            if ($layout['salutation']) {
                $section->addText($layout['salutation'], 'LegalText', array_replace($body, ['alignment' => Jc::LEFT]));
            }
            foreach ($layout['sections'] as $block) {
                if ($block['heading']) {
                    $section->addText($block['heading'], 'LegalBold', 'LegalHeading');
                }
                foreach ($block['paragraphs'] as $paragraph) {
                    $section->addText($paragraph, 'LegalText', 'LegalBody');
                }
            }
            $signatures = $layout['signature_lines'];
            if ($signatures) {
                $table = $section->addTable(['borderSize' => 0, 'cellMargin' => 0]);
                $row = $table->addRow(null, ['cantSplit' => true]);
                foreach (array_slice($signatures, 0, 3) as $signature) {
                    $cell = $row->addCell((int) floor(9072 / min(3, count($signatures))));
                    $cell->addText('________________________', 'LegalText', ['alignment' => Jc::CENTER, 'spaceBefore' => 900, 'spaceAfter' => 0, 'keepNext' => true]);
                    $cell->addText($signature, 'LegalText', ['alignment' => Jc::CENTER, 'spaceAfter' => 0]);
                }
            }
        } else {
            foreach (preg_split('/\R/u', $data['content'] ?? '') as $paragraph) {
                if (trim($paragraph) !== '' && trim($paragraph) !== trim($data['title'])) {
                    $heading = preg_match('/^(?:§\s*\d+|[IVX]+\.\s)/u', trim($paragraph));
                    $section->addText($paragraph, $heading ? 'LegalBold' : 'LegalText', $heading ? 'LegalHeading' : 'LegalBody');
                }
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'legal-draft-');
        try {
            IOFactory::createWriter($word, 'Word2007')->save($file);

            return file_get_contents($file);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function address(Section $section, array $lines, bool $recipient): void
    {
        foreach ($lines as $index => $line) {
            $section->addText($line, 'LegalText', ['alignment' => Jc::LEFT, 'lineHeight' => 1.15,
                'indentation' => ['left' => $recipient ? 4536 : 0], 'spaceAfter' => $index === count($lines) - 1 ? 180 : 0,
                'keepNext' => $index < count($lines) - 1, 'widowControl' => true]);
        }
    }
}
