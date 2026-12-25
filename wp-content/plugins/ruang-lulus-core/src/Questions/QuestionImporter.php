<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Exams\ExamCsv;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\ZipReader;
use RuntimeException;

/** Impor bank soal. Bila ada satu baris yang salah, tidak ada soal yang disimpan. */
final class QuestionImporter
{
    private const int MAX_ROWS = 2000;

    /** @var list<string> */
    private array $errors = [];

    /** @var array<string, int> */
    private array $fileIds = [];

    /** @param array<string, string> $files Gambar dan rekaman: nama file => isi. */
    private function __construct(private readonly array $files)
    {
    }

    /**
     * @param string $file Lokasi file CSV, atau ZIP berisi satu CSV beserta gambar, rekaman, dan simulasi.csv.
     * @return array{created: int, updated: int, skipped: int, exams: int, errors: list<string>}
     */
    public static function run(string $file, bool $isZip, bool $updateExisting): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'exams' => 0, 'errors' => []];

        try {
            [$csv, $files] = $isZip ? ZipReader::csvWithFiles($file, [...QuestionImages::EXTENSIONS, ...QuestionAudio::EXTENSIONS], ExamCsv::FILE) : [(string) file_get_contents($file), []];
            $rows = QuestionCsv::parse($csv);

            if ($rows === []) {
                throw new RuntimeException('File tidak berisi soal.');
            }

            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('Paling banyak ' . self::MAX_ROWS . ' soal dalam satu file.');
            }

            return new self($files)->import($rows, $updateExisting) + $result;
        } catch (RuntimeException $error) {
            return ['errors' => [$error->getMessage()]] + $result;
        }
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array{created: int, updated: int, skipped: int, exams?: int, errors: list<string>}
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

            foreach ($this->fileNames($row) as $name) {
                if (! isset($this->files[$name]) && QuestionFiles::findByName($name) === 0) {
                    $this->errors[] = "Baris {$number}: file {$name} tidak ada di dalam ZIP.";
                }
            }

            // File belum disimpan pada putaran ini, jadi cukup ditandai ada.
            foreach (QuestionValidator::check($this->toInput($row, static fn (string $name): int => $name !== '' ? 1 : 0))['errors'] as $error) {
                $this->errors[] = "Baris {$number}: {$error}";
            }
        }

        ['exams' => $exams, 'errors' => $examErrors] = isset($this->files[ExamCsv::FILE]) ? ExamCsv::read($this->files[ExamCsv::FILE]) : ['exams' => [], 'errors' => []];
        $this->errors = [...$this->errors, ...$examErrors];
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

                $data = QuestionValidator::check($this->toInput($row, $this->fileId(...)))['data'];
                // Status terverifikasi atau terbit di dalam file diabaikan: verifikasi harus dilakukan manusia di sini.
                $complete = QuestionValidator::missingForReview((object) $data) === [];
                $wantsDraft = ($row['status'] ?? '') === QuestionStatus::Draft->value;
                QuestionWorkflow::save($data, $id, $complete && ! $wantsDraft ? QuestionStatus::InReview : QuestionStatus::Draft);
                ++$counts[$id > 0 ? 'updated' : 'created'];

                if ($wpdb->last_error !== '') {
                    throw new RuntimeException("Database menolak soal {$row['kode']}.");
                }
            }

            $counts['exams'] = ExamCsv::save($exams, $updateExisting);

            if ($wpdb->last_error !== '') {
                throw new RuntimeException('Database menolak susunan simulasi.');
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
     * @param callable(string): int $fileId
     * @return array<string, mixed>
     */
    private function toInput(array $row, callable $fileId): array
    {
        // Kolom yang tidak ada di file dibiarkan seperti yang sudah tersimpan.
        $optional = array_filter(['packet' => $row['paket'] ?? null, 'origin' => $row['label_asal'] ?? null], static fn (?string $value): bool => $value !== null);

        return $optional + [
            'type' => $row['tipe'] ?? '',
            'answers' => $row['kunci_isian'] ?? '',
            'points' => $row['skor_a'],
            'code' => $row['kode'],
            'term_id' => QuestionCsv::termIdFromPath($row['kategori']),
            'topic' => $row['topik'] ?? '',
            'indicator' => $row['indikator'] ?? '',
            'level' => strtolower($row['level']),
            'body' => $row['pertanyaan'],
            'image_id' => $fileId($row['gambar'] ?? ''),
            'audio_id' => $fileId($row['audio'] ?? ''),
            'explanation' => $row['pembahasan'] ?? '',
            'reference_year' => $row['tahun_acuan'] ?? '',
            'source_name' => $row['sumber_nama'] ?? '',
            'source_url' => $row['sumber_url'] ?? '',
            'source_note' => $row['catatan_sumber'] ?? '',
            'options' => array_map(static fn (string $letter): array => [
                'body' => $row["opsi_{$letter}"] ?? '',
                'image_id' => $fileId($row["gambar_{$letter}"] ?? ''),
                'weight' => $row["skor_{$letter}"] ?? '',
            ], QuestionCsv::letters()),
        ];
    }

    /**
     * @param array<string, string> $row
     * @return list<string>
     */
    private function fileNames(array $row): array
    {
        $columns = ['gambar', 'audio', ...array_map(static fn (string $letter): string => "gambar_{$letter}", QuestionCsv::letters())];

        return array_values(array_filter(array_map(static fn (string $column): string => $row[$column] ?? '', $columns)));
    }

    private function fileId(string $name): int
    {
        if ($name === '') {
            return 0;
        }

        return $this->fileIds[$name] ??= isset($this->files[$name])
            ? $this->store($name)
            : QuestionFiles::findByName($name);
    }

    private function store(string $name): int
    {
        $isAudio = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), QuestionAudio::EXTENSIONS, true);

        return $isAudio ? QuestionAudio::store($name, $this->files[$name]) : QuestionImages::store($name, $this->files[$name]);
    }
}
