<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuntimeException;

/** Gambar dan rekaman soal di Media Library, supaya ikut tercadangkan bersama situs. */
final class QuestionFiles
{
    private const string META_HASH = 'rl_image_hash';

    /**
     * File dengan nama dan isi yang sama tidak disimpan dua kali. Isinya sudah harus diperiksa pemanggil.
     *
     * @param array<string, string> $extraTypes Jenis file yang tidak diizinkan WordPress secara bawaan.
     */
    public static function store(string $name, string $contents, array $extraTypes = []): int
    {
        $hash = md5("{$name}|{$contents}");
        $existing = self::findBy($hash);

        if ($existing > 0) {
            return $existing;
        }

        $allow = static fn (array $types): array => $types + $extraTypes;
        add_filter('upload_mimes', $allow);
        $upload = wp_upload_bits($name, null, $contents);
        remove_filter('upload_mimes', $allow);

        if ($upload['error']) {
            throw new RuntimeException("{$name}: {$upload['error']}");
        }

        $id = wp_insert_attachment([
            'post_title' => pathinfo($name, PATHINFO_FILENAME),
            'post_mime_type' => $extraTypes[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? $upload['type'],
            'post_status' => 'inherit',
            'meta_input' => [self::META_HASH => $hash],
        ], $upload['file'], 0, true);

        if (is_wp_error($id)) {
            throw new RuntimeException("{$name}: {$id->get_error_message()}");
        }

        return $id;
    }

    /** Mencari file yang sudah pernah diunggah berdasarkan namanya. Gambar dan rekaman boleh bernama sama. */
    public static function findByName(string $name): int
    {
        global $wpdb;

        $isAudio = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), QuestionAudio::EXTENSIONS, true);

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
             WHERE p.post_type = 'attachment' AND p.post_title = %s AND (p.post_mime_type LIKE 'image/%%') = %d ORDER BY p.ID DESC LIMIT 1",
            self::META_HASH,
            pathinfo(sanitize_file_name($name), PATHINFO_FILENAME),
            $isAudio ? 0 : 1,
        ));
    }

    public static function fileName(?int $id): string
    {
        return $id ? get_the_title($id) . '.' . pathinfo((string) get_attached_file($id), PATHINFO_EXTENSION) : '';
    }

    private static function findBy(string $hash): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
            self::META_HASH,
            $hash,
        ));
    }
}
