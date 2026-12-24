<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuntimeException;

/** Gambar soal disimpan di Media Library supaya ikut tercadangkan bersama situs. */
final class QuestionImages
{
    public const array EXTENSIONS = ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif'];
    public const int MAX_BYTES = 2 * MB_IN_BYTES;

    private const string META_HASH = 'rl_image_hash';

    /** Gambar dengan nama dan isi yang sama tidak disimpan dua kali. */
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

        $hash = md5("{$name}|{$contents}");
        $existing = self::findBy(self::META_HASH, $hash);

        if ($existing > 0) {
            return $existing;
        }

        $allowSvg = static fn (array $types): array => $types + ['svg' => 'image/svg+xml'];
        add_filter('upload_mimes', $allowSvg);
        $upload = wp_upload_bits($name, null, $contents);
        remove_filter('upload_mimes', $allowSvg);

        if ($upload['error']) {
            throw new RuntimeException("{$name}: {$upload['error']}");
        }

        $id = wp_insert_attachment([
            'post_title' => pathinfo($name, PATHINFO_FILENAME),
            'post_mime_type' => $extension === 'svg' ? 'image/svg+xml' : $upload['type'],
            'post_status' => 'inherit',
            'meta_input' => [self::META_HASH => $hash],
        ], $upload['file'], 0, true);

        if (is_wp_error($id)) {
            throw new RuntimeException("{$name}: {$id->get_error_message()}");
        }

        return $id;
    }

    /** Mencari gambar yang sudah pernah diunggah berdasarkan nama filenya. */
    public static function findByName(string $name): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
             WHERE p.post_type = 'attachment' AND p.post_title = %s ORDER BY p.ID DESC LIMIT 1",
            self::META_HASH,
            pathinfo(sanitize_file_name($name), PATHINFO_FILENAME),
        ));
    }

    public static function fileName(?int $id): string
    {
        return $id ? get_the_title($id) . '.' . pathinfo((string) get_attached_file($id), PATHINFO_EXTENSION) : '';
    }

    public static function tag(int|string|null $id, string $alt, string $class = ''): string
    {
        $url = $id ? wp_get_attachment_url((int) $id) : false;

        return $url
            ? sprintf('<img class="%s" src="%s" alt="%s" loading="lazy">', esc_attr($class), esc_url($url), esc_attr($alt))
            : '';
    }

    private static function findBy(string $key, string $value): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
            $key,
            $value,
        ));
    }
}
