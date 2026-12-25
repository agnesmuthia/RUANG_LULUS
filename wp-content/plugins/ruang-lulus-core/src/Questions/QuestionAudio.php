<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use finfo;
use RuntimeException;

/** Rekaman untuk soal mendengarkan. Disimpan di Media Library seperti gambar soal. */
final class QuestionAudio
{
    public const array EXTENSIONS = ['mp3', 'm4a', 'ogg'];

    private const int MAX_BYTES = 10 * MB_IN_BYTES;

    public static function store(string $name, string $contents): int
    {
        $name = sanitize_file_name($name);

        if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true) || strlen($contents) > self::MAX_BYTES) {
            throw new RuntimeException("{$name}: rekaman harus MP3, M4A, atau OGG, paling besar 10 MB.");
        }

        $type = (string) new finfo(FILEINFO_MIME_TYPE)->buffer($contents);

        // Rekaman M4A dan OGG sering dikenali sebagai wadahnya.
        if (! str_starts_with($type, 'audio/') && ! in_array($type, ['video/mp4', 'application/ogg', 'video/ogg'], true)) {
            throw new RuntimeException("{$name}: isi file bukan rekaman suara.");
        }

        return QuestionFiles::store($name, $contents);
    }

    public static function tag(int|string|null $id, string $label): string
    {
        $url = $id ? wp_get_attachment_url((int) $id) : false;

        return $url
            ? sprintf('<figure class="rl-rekaman"><figcaption>%s</figcaption><audio controls preload="metadata" src="%s"></audio></figure>', esc_html($label), esc_url($url))
            : '';
    }
}
