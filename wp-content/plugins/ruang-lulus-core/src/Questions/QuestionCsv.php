<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuntimeException;

/** Format CSV bank soal. Impor dan ekspor memakai kolom yang sama. */
final class QuestionCsv
{
    private const array LETTERS = ['a', 'b', 'c', 'd', 'e'];

    private const array REQUIRED = ['kode', 'kategori', 'level', 'pertanyaan', 'skor_a', 'skor_b'];

    /** @return list<string> */
    public static function columns(): array
    {
        $perOption = static fn (string $prefix): array => array_map(static fn (string $l): string => "{$prefix}_{$l}", self::LETTERS);

        return [
            'kode', 'paket', 'kategori', 'topik', 'indikator', 'level', 'tipe', 'pertanyaan', 'gambar', 'audio',
            ...$perOption('opsi'), ...$perOption('gambar'), ...$perOption('skor'), 'kunci_isian',
            'pembahasan', 'tahun_acuan', 'sumber_nama', 'sumber_url', 'catatan_sumber', 'label_asal', 'status',
        ];
    }

    /**
     * @param list<string> $required Kolom yang harus ada.
     * @return array<int, array<string, string>> Kunci larik adalah nomor baris di file, mulai dari 2.
     */
    public static function parse(string $contents, array $required = self::REQUIRED): array
    {
        $contents = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        if (! mb_check_encoding($contents, 'UTF-8')) {
            throw new RuntimeException('File harus berformat UTF-8. Di Excel pilih "CSV UTF-8 (Comma delimited)".');
        }

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $contents);
        rewind($stream);

        $firstLine = (string) fgets($stream);
        rewind($stream);
        // Excel dengan pengaturan Indonesia memakai titik koma sebagai pemisah.
        $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $header = array_map(
            static fn (?string $name): string => strtolower(trim((string) $name)),
            fgetcsv($stream, null, $separator, '"', '') ?: [],
        );
        $missing = array_diff($required, $header);

        if ($missing !== []) {
            throw new RuntimeException('Kolom wajib tidak ada: ' . implode(', ', $missing) . '.');
        }

        $rows = [];
        $number = 1;

        while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            ++$number;

            if ($cells === [null] || implode('', $cells) === '') {
                continue;
            }

            if (count($cells) !== count($header)) {
                throw new RuntimeException("Baris {$number}: jumlah kolom tidak sama dengan judul. Periksa tanda kutip pada teks yang memuat koma.");
            }

            $rows[$number] = array_combine($header, array_map(self::unescape(...), $cells));
        }

        fclose($stream);

        return $rows;
    }

    /** @param list<int> $ids */
    public static function export(array $ids): string
    {
        $stream = fopen('php://temp', 'r+b');
        // Penanda UTF-8 supaya Excel membaca huruf khusus dengan benar.
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, self::columns(), ',', '"', '');

        foreach (array_chunk($ids, 200) as $chunk) {
            $questions = QuestionRepository::findMany($chunk);

            foreach ($chunk as $id) {
                if (isset($questions[$id])) {
                    fputcsv($stream, array_map(self::escape(...), self::row($questions[$id])), ',', '"', '');
                }
            }
        }

        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    /** Alamat bertingkat, misalnya asn/cpns/twk/nasionalisme. */
    public static function termIdFromPath(string $path): int
    {
        $path = trim(strtolower($path), "/ \t");
        $seeded = (int) (get_option('rl_seeded_categories', [])[$path] ?? 0);

        if ($seeded > 0 && term_exists($seeded, CategoryTaxonomy::NAME)) {
            return $seeded;
        }

        $parent = 0;

        foreach (explode('/', $path) as $slug) {
            $found = get_terms([
                'taxonomy' => CategoryTaxonomy::NAME, 'slug' => $slug, 'parent' => $parent, 'hide_empty' => false, 'fields' => 'ids',
            ]);

            if (! is_array($found) || $found === []) {
                return 0;
            }

            $parent = (int) $found[0];
        }

        return $parent;
    }

    /** @return list<string> */
    public static function letters(): array
    {
        return self::LETTERS;
    }

    /** @return list<string> */
    private static function row(object $question): array
    {
        $type = QuestionType::from($question->type);
        $isShort = $type === QuestionType::Short;
        $option = static fn (int $index): ?object => $isShort ? null : $question->options[$index] ?? null;
        $indexes = array_keys(self::LETTERS);

        return array_map(strval(...), [
            $question->code,
            $question->packet,
            self::pathOf((int) $question->term_id),
            $question->topic,
            $question->indicator,
            $question->level,
            $type->input(),
            $question->body,
            QuestionFiles::fileName((int) $question->image_id),
            QuestionFiles::fileName((int) $question->audio_id),
            ...array_map(static fn (int $i): string => $option($i)->body ?? '', $indexes),
            ...array_map(static fn (int $i): string => QuestionFiles::fileName((int) ($option($i)->image_id ?? 0)), $indexes),
            ...array_map(static fn (int $i): string => $isShort && $i === 0 ? $question->options[0]->weight : $option($i)->weight ?? '', $indexes),
            $isShort ? implode('|', array_column($question->options, 'body')) : '',
            $question->explanation,
            $question->reference_year ?? '',
            $question->source_name,
            $question->source_url,
            $question->source_note,
            $question->origin,
            $question->status,
        ]);
    }

    private static function pathOf(int $termId): string
    {
        $key = array_search($termId, (array) get_option('rl_seeded_categories', []), true);

        if (is_string($key)) {
            return $key;
        }

        $chain = [$termId, ...get_ancestors($termId, CategoryTaxonomy::NAME, 'taxonomy')];

        return implode('/', array_map(
            static fn (int $id): string => get_term($id, CategoryTaxonomy::NAME)->slug ?? '',
            array_reverse($chain),
        ));
    }

    /** Sel yang diawali tanda rumus diberi kutip tunggal supaya tidak dijalankan Excel. */
    private static function escape(string $cell): string
    {
        return preg_match('/^\'*[=+\-@\t\r]/', $cell) === 1 ? "'{$cell}" : $cell;
    }

    private static function unescape(?string $cell): string
    {
        $cell = trim((string) $cell);

        return preg_match('/^\'+[=+\-@]/', $cell) === 1 ? substr($cell, 1) : $cell;
    }
}
