<?php

namespace App\Support;

class OfferDesign
{
    public const DEFAULT = 'classic';

    public const STYLES = [
        'classic' => ['label' => 'Obecny', 'description' => 'Dotychczasowy układ. Bez zmian dla istniejących firm.', 'font' => 'DejaVu Sans', 'word_font' => 'Calibri', 'title_size' => 18, 'title_align' => 'center', 'heading_size' => 9, 'body_size' => 11, 'cell_margin' => 80, 'stack_parties' => false, 'reverse_header' => false, 'numbered' => false, 'party_fill' => true],
        'technical' => ['label' => 'Techniczny', 'description' => 'Zwarte zestawienia, nagłówek od numeru oferty i numerowane sekcje.', 'font' => 'DejaVu Sans Mono', 'word_font' => 'Consolas', 'title_size' => 16, 'title_align' => 'left', 'heading_size' => 10, 'body_size' => 10, 'cell_margin' => 55, 'stack_parties' => false, 'reverse_header' => true, 'numbered' => true, 'party_fill' => false],
        'editorial' => ['label' => 'Elegancki', 'description' => 'Typografia szeryfowa, duży tytuł i dane stron jedna pod drugą.', 'font' => 'DejaVu Serif', 'word_font' => 'Georgia', 'title_size' => 23, 'title_align' => 'center', 'heading_size' => 13, 'body_size' => 11, 'cell_margin' => 110, 'stack_parties' => true, 'reverse_header' => false, 'numbered' => false, 'party_fill' => false],
        'minimal' => ['label' => 'Minimalny', 'description' => 'Lekka, oszczędna forma, małe nagłówki i tytuł wyrównany do lewej.', 'font' => 'DejaVu Sans', 'word_font' => 'Arial', 'title_size' => 17, 'title_align' => 'left', 'heading_size' => 9, 'body_size' => 10, 'cell_margin' => 65, 'stack_parties' => false, 'reverse_header' => false, 'numbered' => false, 'party_fill' => false],
        'modern' => ['label' => 'Nowoczesny', 'description' => 'Duży tytuł po lewej, przestronny układ i wyraźne karty stron.', 'font' => 'DejaVu Sans', 'word_font' => 'Trebuchet MS', 'title_size' => 25, 'title_align' => 'left', 'heading_size' => 12, 'body_size' => 11, 'cell_margin' => 120, 'stack_parties' => true, 'reverse_header' => true, 'numbered' => false, 'party_fill' => true],
    ];

    public static function key(?string $key): string
    {
        return array_key_exists((string) $key, self::STYLES) ? $key : self::DEFAULT;
    }

    public static function profile(?string $key): array
    {
        return self::STYLES[self::key($key)];
    }
}
