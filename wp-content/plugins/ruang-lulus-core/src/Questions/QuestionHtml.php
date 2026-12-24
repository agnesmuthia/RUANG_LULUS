<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/** Soal hanya boleh memakai format teks sederhana. */
final class QuestionHtml
{
    public const string HINT = 'Boleh memakai <br>, <strong>, <em>, <u>, <sub>, <sup>, <p>, <ul>, <ol>, <li>, <pre>, <code>, serta <table> dengan <tr>, <th>, <td>.';

    private const array ALLOWED = [
        'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [],
        'sub' => [], 'sup' => [], 'p' => [], 'ul' => [], 'ol' => [], 'li' => [],
        // Kode program pada soal informatika.
        'pre' => [], 'code' => [],
        'table' => [], 'tr' => [], 'th' => [], 'td' => [],
    ];

    public static function clean(string $html): string
    {
        return trim(wp_kses($html, self::ALLOWED));
    }

    /** Cuplikan satu baris untuk daftar. */
    public static function excerpt(string $html, int $words): string
    {
        return wp_trim_words((string) preg_replace('/<(br|p|pre|li|table|tr|th|td)\b/i', ' <$1', $html), $words);
    }

    /** Ganti baris biasa di kotak teks admin ikut tampil sebagai baris baru. */
    public static function display(string $html): string
    {
        $clean = self::clean($html);

        return array_any(['<br', '<p>', '<table', '<pre'], static fn (string $tag): bool => str_contains($clean, $tag)) ? $clean : nl2br($clean);
    }
}
