<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use PclZip;
use RuntimeException;

/** ZIP dibaca di memori, jadi tidak ada file dari dalamnya yang ditulis ke folder situs. */
final class ZipReader
{
    private const int MAX_UNPACKED = 60 * MB_IN_BYTES;

    /**
     * @param list<string> $extensions File dengan akhiran lain diabaikan.
     * @return array{string, array<string, string>} Isi satu-satunya CSV, lalu nama file => isi untuk file lainnya.
     */
    public static function csvWithFiles(string $file, array $extensions): array
    {
        require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';

        $zip = new PclZip($file);
        $entries = $zip->listContent();

        if (! is_array($entries)) {
            throw new RuntimeException('File ZIP tidak bisa dibuka.');
        }

        $wanted = [];
        $total = 0;

        foreach ($entries as $entry) {
            $extension = strtolower(pathinfo($entry['filename'], PATHINFO_EXTENSION));
            $isJunk = $entry['folder'] || str_starts_with($entry['filename'], '__MACOSX/') || str_starts_with(basename($entry['filename']), '.');

            if (! $isJunk && in_array($extension, ['csv', ...$extensions], true)) {
                $wanted[] = $entry['index'];
                $total += $entry['size'];
            }
        }

        if ($total > self::MAX_UNPACKED) {
            throw new RuntimeException('Isi ZIP terlalu besar. Bagi menjadi beberapa file.');
        }

        $contents = $wanted === [] ? [] : $zip->extract(PCLZIP_OPT_BY_INDEX, implode(',', $wanted), PCLZIP_OPT_EXTRACT_AS_STRING);
        $csv = [];
        $files = [];

        foreach (is_array($contents) ? $contents : [] as $entry) {
            $name = basename($entry['filename']);
            str_ends_with(strtolower($name), '.csv') ? $csv[] = $entry['content'] : $files[$name] = $entry['content'];
        }

        if (count($csv) !== 1) {
            throw new RuntimeException('ZIP harus berisi tepat satu file CSV. Ditemukan ' . count($csv) . '.');
        }

        return [$csv[0], $files];
    }
}
