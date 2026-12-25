<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuntimeException;

/** Gambar soal dan pilihannya. */
final class QuestionImages
{
    public const array EXTENSIONS = ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif'];
    public const int MAX_BYTES = 2 * MB_IN_BYTES;

    public static function store(string $name, string $contents): int
    {
        $name = sanitize_file_name($name);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! in_array($extension, self::EXTENSIONS, true) || strlen($contents) > self::MAX_BYTES) {
            throw new RuntimeException("{$name}: gambar harus SVG, PNG, JPG, WebP, atau GIF, paling besar 2 MB.");
        }

        if ($extension === 'svg') {
            $contents = SvgSanitizer::clean($contents) ?? throw new RuntimeException("{$name}: isi SVG tidak sah.");
        } elseif (@getimagesizefromstring($contents) === false) {
            throw new RuntimeException("{$name}: isi file bukan gambar.");
        }

        return QuestionFiles::store($name, $contents, ['svg' => 'image/svg+xml']);
    }

    public static function tag(int|string|null $id, string $alt, string $class = ''): string
    {
        $url = $id ? wp_get_attachment_url((int) $id) : false;

        return $url
            ? sprintf('<img class="%s" src="%s" alt="%s" loading="lazy">', esc_attr($class), esc_url($url), esc_attr($alt))
            : '';
    }
}
