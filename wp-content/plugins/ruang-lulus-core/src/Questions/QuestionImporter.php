<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use PclZip;
use RuangLulus\Core\Support\AuditLog;
use RuntimeException;

/** Impor bank soal. Bila ada satu baris yang salah, tidak ada soal yang disimpan. */
final class QuestionImporter
{
    private const int MAX_ROWS = 2000;
    private const int MAX_UNPACKED = 60 * MB_IN_BYTES;

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, int> */
    private array $imageIds = [];

    /** @param array<string, string> $images Nama file => isi. */
    private function __construct(private readonly array $images)
    {
    }

    /**
     * @param string $file Lokasi file CSV, atau ZIP berisi satu CSV beserta gambarnya.
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    public static function run(string $file, bool $isZip, bool $updateExisting): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];

        try {
            [$csv, $images] = $isZip ? self::unpack($file) : [(string) file_get_contents($file), []];
            $rows = QuestionCsv::parse($csv);

            if ($rows === []) {
                throw new RuntimeException('File tidak berisi soal.');
            }

            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('Paling banyak ' . self::MAX_ROWS . ' soal dalam satu file.');
            }

            return new self($images)->import($rows, $updateExisting) + $result;
        } catch (RuntimeException $error) {
            return ['errors' => [$error->getMessage()]] + $result;
        }
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array{created: int, updated: int, skipped: int, errors: list<string>}
     */
    private function import(array $rows, bool $updateExisting): array
    {
        global $wpdb;

        $codes = [];

        // Putaran pertama hanya memeriksa, tanpa menulis apa pun.
        foreach ($rows as $number => $row) {
            $code = strtoupper($row['kode']);

            if (isset($codes[$code])) {
                $this->errors[] = "Baris {$number}: kode {$code} sudah dipakai di baris {$codes[$code]}.";
            }

            $codes[$code] = $number;

            foreach ($this->imageNames($row) as $name) {
                if (! isset($this->images[$name]) && QuestionImages::findByName($name) === 0) {
                    $this->errors[] = "Baris {$number}: gambar {$name} tidak ada di dalam ZIP.";
                }
            }

            // Gambar belum disimpan pada putaran ini, jadi cukup ditandai ada.
            foreach (QuestionValidator::check($this->toInput($row, static fn (string $name): int => $name !== '' ? 1 : 0))['errors'] as $error) {
                $this->errors[] = "Baris {$number}: {$error}";
            }
        }

        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        if ($this->errors !== []) {
            return $counts + ['errors' => $this->errors];
        }

        $wpdb->query('START TRANSACTION');

        try {
            foreach ($rows as $row) {
                $id = QuestionRepository::idByCode(strtoupper($row['kode']));

                if ($id > 0 && ! $updateExisting) {
                    ++$counts['skipped'];
                    continue;
                }

                $data = QuestionValidator::check($this->toInput($row, $this->imageId(...)))['data'];
                // Status terverifikasi atau terbit di dalam file diabaikan: verifikasi harus dilakukan manusia di sini.
                $complete = QuestionValidator::missingForReview((object) $data) === [];
                $wantsDraft = ($row['status'] ?? '') === QuestionStatus::Draft->value;
                QuestionWorkflow::save($data, $id, $complete && ! $wantsDraft ? QuestionStatus::InReview : QuestionStatus::Draft);
                ++$counts[$id > 0 ? 'updated' : 'created'];

                if ($wpdb->last_error !== '') {
                    throw new RuntimeException("Database menolak soal {$row['kode']}.");
                }
            }
        } catch (RuntimeException $error) {
            $wpdb->query('ROLLBACK');
            wp_cache_flush();

            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [$error->getMessage()]];
        }

        $wpdb->query('COMMIT');
        AuditLog::record('questions_imported', 'question', 0, "baru {$counts['created']}, diperbarui {$counts['updated']}, dilewati {$counts['skipped']}");

        return $counts + ['errors' => []];
    }

    /**
     * @param array<string, string> $row
     * @param callable(string): int $imageId
     * @return array<string, mixed>
     */
    private function toInput(array $row, callable $imageId): array
    {
        return (isset($row['paket']) ? ['packet' => $row['paket']] : []) + [
            'code' => $row['kode'],
            'term_id' => QuestionCsv::termIdFromPath($row['kategori']),
            'topic' => $row['topik'] ?? '',
            'indicator' => $row['indikator'] ?? '',
            'level' => strtolower($row['level']),
            'body' => $row['pertanyaan'],
            'image_id' => $imageId($row['gambar'] ?? ''),
            'explanation' => $row['pembahasan'] ?? '',
            'reference_year' => $row['tahun_acuan'] ?? '',
            'source_name' => $row['sumber_nama'] ?? '',
            'source_url' => $row['sumber_url'] ?? '',
            'source_note' => $row['catatan_sumber'] ?? '',
            'options' => array_map(static fn (string $letter): array => [
                'body' => $row["opsi_{$letter}"] ?? '',
                'image_id' => $imageId($row["gambar_{$letter}"] ?? ''),
                'weight' => $row["skor_{$letter}"] ?? '',
            ], QuestionCsv::letters()),
        ];
    }

    /**
     * @param array<string, string> $row
     * @return list<string>
     */
    private function imageNames(array $row): array
    {
        $columns = ['gambar', ...array_map(static fn (string $letter): string => "gambar_{$letter}", QuestionCsv::letters())];

        return array_values(array_filter(array_map(static fn (string $column): string => $row[$column] ?? '', $columns)));
    }

    private function imageId(string $name): int
    {
        if ($name === '') {
            return 0;
        }

        return $this->imageIds[$name] ??= isset($this->images[$name])
            ? QuestionImages::store($name, $this->images[$name])
            : QuestionImages::findByName($name);
    }

    /**
     * ZIP dibaca di memori, jadi tidak ada file dari dalamnya yang ditulis ke folder situs.
     *
     * @return array{string, array<string, string>}
     */
    private static function unpack(string $file): array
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

            if (! $isJunk && in_array($extension, ['csv', ...QuestionImages::EXTENSIONS], true)) {
                $wanted[] = $entry['index'];
                $total += $entry['size'];
            }
        }

        if ($total > self::MAX_UNPACKED) {
            throw new RuntimeException('Isi ZIP terlalu besar. Bagi menjadi beberapa file.');
        }

        $files = $wanted === [] ? [] : $zip->extract(PCLZIP_OPT_BY_INDEX, implode(',', $wanted), PCLZIP_OPT_EXTRACT_AS_STRING);
        $csv = [];
        $images = [];

        foreach (is_array($files) ? $files : [] as $entry) {
            $name = basename($entry['filename']);
            str_ends_with(strtolower($name), '.csv') ? $csv[] = $entry['content'] : $images[$name] = $entry['content'];
        }

        if (count($csv) !== 1) {
            throw new RuntimeException('ZIP harus berisi tepat satu file CSV. Ditemukan ' . count($csv) . '.');
        }

        return [$csv[0], $images];
    }
}
