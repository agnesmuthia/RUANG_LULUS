<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use PclZip;
use RuangLulus\Core\Support\Time;
use RuntimeException;

/**
 * Kata kunci yang benar-benar diketik orang di Google, dari file ekspor laporan Performa di Search Console.
 *
 * @phpstan-type Query array{query: string, clicks: int, impressions: int, position: float}
 */
final class SearchQueries
{
    private const string OPTION = 'rl_search_queries';
    private const int LIMIT = 500;
    private const int MAX_CSV = 5 * MB_IN_BYTES;
    /** Judul kolom pertama dalam bahasa Inggris atau Indonesia: "Top queries", "Kueri teratas". */
    private const string HEADER = '/quer|kueri/i';

    /** @return array{at: string, rows: list<Query>} */
    public static function stored(): array
    {
        return (array) get_option(self::OPTION, []) + ['at' => '', 'rows' => []];
    }

    /** @return int Jumlah kata kunci yang disimpan. */
    public static function import(string $file): int
    {
        $rows = null;

        foreach (self::csvFiles($file) as $csv) {
            $rows ??= self::parse($csv);
        }

        if ($rows === null) {
            throw new RuntimeException('Tabel kata kunci tidak ditemukan. Di Search Console buka Performa, klik Ekspor, pilih Download CSV, lalu unggah file ZIP-nya tanpa diubah.');
        }

        usort($rows, static fn (array $a, array $b): int => $b['impressions'] <=> $a['impressions']);
        $rows = array_slice($rows, 0, self::LIMIT);
        update_option(self::OPTION, ['at' => Time::now(), 'rows' => $rows], false);

        return count($rows);
    }

    /**
     * Kata kunci yang halamannya sudah hampir terlihat. Memperbaiki halaman seperti ini lebih cepat berhasil daripada mulai dari nol.
     *
     * @return list<Query>
     */
    public static function opportunities(int $limit = 15): array
    {
        return array_slice(array_values(array_filter(
            self::stored()['rows'],
            static fn (array $row): bool => $row['position'] > 3 && $row['position'] <= 20 && $row['impressions'] >= 5,
        )), 0, $limit);
    }

    /** Berapa kali pencarian yang memuat semua kata ini menampilkan situsmu. */
    public static function impressionsFor(string $phrase): int
    {
        $words = preg_split('/\s+/u', mb_strtolower($phrase), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_sum(array_column(array_filter(
            self::stored()['rows'],
            static fn (array $row): bool => array_all($words, static fn (string $word): bool => str_contains(mb_strtolower($row['query']), $word)),
        ), 'impressions'));
    }

    /** @return list<string> */
    private static function csvFiles(string $file): array
    {
        if (file_get_contents($file, length: 2) !== 'PK') {
            return [(string) file_get_contents($file, length: self::MAX_CSV)];
        }

        require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';

        $zip = new PclZip($file);
        $wanted = array_column(array_filter(
            $zip->listContent() ?: [],
            static fn (array $entry): bool => str_ends_with(strtolower($entry['filename']), '.csv') && $entry['size'] <= self::MAX_CSV,
        ), 'index');
        $contents = $wanted === [] ? [] : $zip->extract(PCLZIP_OPT_BY_INDEX, implode(',', array_slice($wanted, 0, 12)), PCLZIP_OPT_EXTRACT_AS_STRING);

        return array_column(is_array($contents) ? $contents : [], 'content');
    }

    /** @return list<Query>|null */
    private static function parse(string $csv): ?array
    {
        $lines = preg_split('/\R/', trim(str_replace("\xEF\xBB\xBF", '', $csv))) ?: [];
        $separator = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $read = static fn (string $line): array => str_getcsv($line, $separator, '"', '');
        $header = $read(array_shift($lines) ?? '');

        if (count($header) < 5 || preg_match(self::HEADER, (string) $header[0]) !== 1) {
            return null;
        }

        $rows = [];

        foreach (array_filter($lines) as $line) {
            $cells = $read($line);

            if (count($cells) >= 5) {
                $rows[] = [
                    'query' => mb_substr(sanitize_text_field((string) $cells[0]), 0, 150),
                    'clicks' => self::whole((string) $cells[1]),
                    'impressions' => self::whole((string) $cells[2]),
                    'position' => (float) str_replace(',', '.', (string) $cells[4]),
                ];
            }
        }

        return $rows;
    }

    /** Menerima 1200, 1,200, maupun 1.200. */
    private static function whole(string $number): int
    {
        return (int) preg_replace('/\D/', '', $number);
    }
}
