<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionValidator;

/**
 * File simulasi.csv di dalam ZIP soal. Isinya susunan paket, jadi ujian baru tidak memerlukan perubahan kode.
 * Hasilnya selalu draf: angka dan soalnya tetap diperiksa manusia sebelum terbit.
 */
final class ExamCsv
{
    public const string FILE = 'simulasi.csv';

    private const array REQUIRED = ['paket', 'judul', 'kategori', 'tingkat', 'menit', 'bagian'];

    /**
     * @return array{exams: list<array{data: array<string, mixed>, sections: list<array{term_id: int, question_count: int, passing_score: int|null}>}>, errors: list<string>}
     */
    public static function read(string $contents): array
    {
        $exams = [];
        $errors = [];
        $seen = [];

        foreach (QuestionCsv::parse($contents, self::REQUIRED) as $number => $row) {
            $packet = QuestionValidator::packet($row['paket']);
            $title = mb_substr(sanitize_text_field($row['judul']), 0, 190);
            $termId = QuestionCsv::termIdFromPath($row['kategori']);
            $tier = match (strtolower($row['tingkat'])) {
                'gratis' => Tier::Free,
                'premium' => Tier::Premium,
                'pro' => Tier::Pro,
                default => null,
            };
            $sections = self::sections($row['bagian']);
            $total = array_sum(array_column($sections ?? [], 'question_count'));
            $minutes = (int) $row['menit'];
            $free = absint($row['soal_gratis'] ?? 0);
            $problems = array_keys(array_filter([
                'kode paket kosong' => $packet === '',
                "paket {$packet} tertulis dua kali" => isset($seen[$packet]),
                'judul harus diakhiri nomor paket, misalnya "Paket 2"' => preg_match('/\S\s+Paket \d+$/u', $title) !== 1,
                "kategori {$row['kategori']} tidak ada" => $termId === 0,
                'tingkat harus gratis, premium, atau pro' => $tier === null,
                'menit harus 1 sampai 600' => $minutes < 1 || $minutes > 600,
                'bagian ditulis seperti asn/cpns/twk=30, dipisah tanda |, dan semua kategorinya harus ada' => $sections === null,
                'soal_gratis hanya untuk tingkat gratis, dan harus lebih sedikit daripada jumlah soal' => $free > 0 && ($tier !== Tier::Free || $free >= $total),
            ]));
            $seen[$packet] = true;

            foreach ($problems as $problem) {
                $errors[] = self::FILE . " baris {$number}: {$problem}.";
            }

            if ($problems === []) {
                $exams[] = ['data' => [
                    'term_id' => $termId,
                    'title' => $title,
                    'description' => sanitize_textarea_field($row['keterangan'] ?? ''),
                    'duration_minutes' => $minutes,
                    'reference_year' => absint($row['tahun_acuan'] ?? 0) ?: null,
                    'packet' => $packet,
                    'min_tier' => $tier->value,
                    'free_questions' => $free,
                    'shuffle_questions' => strtolower($row['acak_soal'] ?? '') === 'tidak' ? 0 : 1,
                    'wrong_penalty' => min(5, absint($row['pengurang'] ?? 0)),
                ], 'sections' => $sections];
            }
        }

        return compact('exams', 'errors');
    }

    /**
     * Paket baru dibuat sebagai draf. Draf lama hanya diganti bila diminta, dan simulasi terbit tidak pernah disentuh.
     *
     * @param list<array{data: array<string, mixed>, sections: list<array{term_id: int, question_count: int, passing_score: int|null}>}> $exams
     * @return int Jumlah draf yang dibuat atau diganti.
     */
    public static function save(array $exams, bool $updateExisting): int
    {
        $existing = array_column(ExamRepository::all(), null, 'packet');
        $saved = 0;

        foreach ($exams as ['data' => $data, 'sections' => $sections]) {
            $current = $existing[$data['packet']] ?? null;

            if ($current !== null && (! $updateExisting || $current->status !== ExamStatus::Draft->value)) {
                continue;
            }

            $new = $current === null ? ['slug' => sanitize_title($data['title'] . ' ' . $data['packet']), 'status' => ExamStatus::Draft->value] : [];
            ExamRepository::save([...$data, ...$new], $sections, (int) ($current->id ?? 0));
            ++$saved;
        }

        return $saved;
    }

    /**
     * @param string $text Contoh: "asn/cpns/twk=30@65 | asn/cpns/tiu=35@80". Angka setelah @ adalah ambang nilai, boleh tidak ditulis.
     * @return list<array{term_id: int, question_count: int, passing_score: int|null}>|null Kosong bila ada bagian yang salah.
     */
    private static function sections(string $text): ?array
    {
        $sections = [];

        foreach (explode('|', $text) as $part) {
            if (preg_match('~^\s*([a-z0-9/-]+)\s*=\s*([1-9]\d{0,2})\s*(?:@\s*(\d{1,4}))?\s*$~i', $part, $match) !== 1) {
                return null;
            }

            $termId = QuestionCsv::termIdFromPath($match[1]);

            if ($termId === 0) {
                return null;
            }

            $sections[] = ['term_id' => $termId, 'question_count' => (int) $match[2], 'passing_score' => isset($match[3]) ? (int) $match[3] : null];
        }

        return $sections;
    }
}
