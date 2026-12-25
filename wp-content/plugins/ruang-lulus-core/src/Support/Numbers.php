<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

/** Teks situs berbahasa Indonesia, jadi angkanya ikut (4.400), walau bahasa WordPress masih Inggris. */
final class Numbers
{
    public static function register(): void
    {
        if (! is_admin()) {
            add_filter('number_format_i18n', static fn (string $formatted, float $number, int $decimals): string => number_format($number, absint($decimals), ',', '.'), 10, 3);
        }
    }
}
