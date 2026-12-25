<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Catalog\CategoryTaxonomy;

/** Membersihkan dan memeriksa isian soal, baik dari formulir admin maupun dari CSV. */
final class QuestionValidator
{
    public const int MAX_OPTIONS = 5;
    public const int MAX_WEIGHT = 5;

    /**
     * @param array<string, mixed> $input options: list<array{body: string, image_id: int|null, weight: string}>, atau answers dan points untuk isian
     * @return array{data: array<string, mixed>, errors: list<string>}
     */
    public static function check(array $input): array
    {
        $errors = [];
        $text = static fn (string $key, int $length): string
            => mb_substr(sanitize_text_field((string) ($input[$key] ?? '')), 0, $length);

        $data = [
            'code' => strtoupper($text('code', 40)),
            'term_id' => (int) ($input['term_id'] ?? 0),
            'topic' => $text('topic', 190),
            'indicator' => $text('indicator', 255),
            'level' => $text('level', 20),
            'body' => QuestionHtml::clean((string) ($input['body'] ?? '')),
            'image_id' => ((int) ($input['image_id'] ?? 0)) ?: null,
            'audio_id' => ((int) ($input['audio_id'] ?? 0)) ?: null,
            'explanation' => QuestionHtml::clean((string) ($input['explanation'] ?? '')),
            'reference_year' => ((int) ($input['reference_year'] ?? 0)) ?: null,
            'source_name' => $text('source_name', 255),
            'source_url' => mb_substr(sanitize_url((string) ($input['source_url'] ?? ''), ['https', 'http']), 0, 500),
            'source_note' => $text('source_note', 255),
        ];

        // Tanpa kolom paket, paket yang sudah tersimpan tidak diubah.
        if (isset($input['packet'])) {
            $data['packet'] = self::packet((string) $input['packet']);
        }

        if (isset($input['origin'])) {
            $data['origin'] = $text('origin', 190);
        }

        if (preg_match('/^[A-Z0-9][A-Z0-9-]{2,39}$/', $data['code']) !== 1) {
            $errors[] = 'Kode harus 3 sampai 40 karakter: huruf, angka, dan tanda hubung.';
        }

        if (! term_exists($data['term_id'], CategoryTaxonomy::NAME)) {
            $errors[] = 'Kategori tidak ditemukan.';
        }

        if (Level::tryFrom($data['level']) === null) {
            $errors[] = 'Level harus beginner, intermediate, advanced, atau expert.';
        }

        if ($data['body'] === '') {
            $errors[] = 'Pertanyaan belum diisi.';
        }

        if ($data['reference_year'] !== null && ($data['reference_year'] < 1945 || $data['reference_year'] > (int) gmdate('Y') + 1)) {
            $errors[] = 'Tahun acuan tidak masuk akal.';
        }

        $input['type'] = strtolower(trim((string) ($input['type'] ?? '')));
        $type = QuestionType::fromInput($input['type']);

        if ($type === null) {
            $errors[] = "Tipe {$input['type']} tidak dikenal. Isi " . implode(', ', array_map(static fn (QuestionType $case): string => $case->input(), QuestionType::choices())) . '.';
        }

        if ($type === QuestionType::Short) {
            $data['options'] = self::shortAnswers((string) ($input['answers'] ?? ''), trim((string) ($input['points'] ?? '')), $errors);
            $data['type'] = $type->value;

            return ['data' => $data, 'errors' => $errors];
        }

        $data['options'] = self::options((array) ($input['options'] ?? []), $errors);
        $scores = array_filter(array_column($data['options'], 'weight'));
        $scored = count($scores);
        $data['type'] = match (true) {
            $type?->hasMarks() === true => $type->value,
            // Satu pilihan bernilai berarti benar/salah. Lebih dari satu berarti berbobot seperti TKP.
            $scored > 1 => QuestionType::Weighted->value,
            default => QuestionType::Single->value,
        };

        if ($scored === 0) {
            $errors[] = 'Belum ada kunci jawaban. Isi skor lebih dari 0 pada pilihan yang benar.';
        }

        if ($type?->hasMarks() === true && count(array_unique($scores)) > 1) {
            $errors[] = 'Untuk bentuk soal ini, semua pilihan yang benar harus memakai skor yang sama. Skor itu adalah nilai seluruh soal.';
        }

        if ($type === QuestionType::Multiple && $scored === 1) {
            $errors[] = 'Pilihan ganda kompleks butuh sedikitnya dua jawaban benar. Bila hanya satu, pakai tipe pilihan.';
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /** Penanda paket, misalnya cpns-01. */
    public static function packet(string $value): string
    {
        return substr(sanitize_title($value), 0, 64);
    }

    /**
     * Syarat tambahan sebelum soal boleh ditinjau atau diverifikasi.
     *
     * @return list<string>
     */
    public static function missingForReview(object $question): array
    {
        return array_keys(array_filter([
            'pembahasan' => $question->explanation === '',
            'indikator' => $question->indicator === '',
            'tahun acuan' => $question->reference_year === null,
            'sumber' => $question->source_name === '',
        ]));
    }

    /**
     * @param list<string> $errors
     * @return list<array{body: string, image_id: null, weight: int}>
     */
    private static function shortAnswers(string $answers, string $points, array &$errors): array
    {
        $keys = ShortAnswer::keys($answers);
        $points = $points === '' ? '1' : $points;

        if ($keys === [] || count($keys) > ShortAnswer::MAX_KEYS) {
            $errors[] = 'Kunci isian harus berisi 1 sampai ' . ShortAnswer::MAX_KEYS . ' jawaban, dipisah tanda |.';
        }

        if (! ctype_digit($points) || (int) $points < 1 || (int) $points > self::MAX_WEIGHT) {
            $errors[] = 'Poin isian harus angka 1 sampai ' . self::MAX_WEIGHT . '.';
        }

        return array_map(static fn (string $key): array => ['body' => $key, 'image_id' => null, 'weight' => (int) $points], $keys);
    }

    /**
     * @param array<int, array<string, mixed>> $input
     * @param list<string> $errors
     * @return list<array{body: string, image_id: int|null, weight: int}>
     */
    private static function options(array $input, array &$errors): array
    {
        $options = [];
        $hasGap = false;

        foreach (array_slice(array_values($input), 0, self::MAX_OPTIONS) as $index => $option) {
            $letter = chr(65 + $index);
            $body = QuestionHtml::clean((string) ($option['body'] ?? ''));
            $imageId = ((int) ($option['image_id'] ?? 0)) ?: null;
            $weight = trim((string) ($option['weight'] ?? ''));

            if ($body === '' && $imageId === null) {
                $hasGap = true;

                if ($weight !== '' && $weight !== '0') {
                    $errors[] = "Pilihan {$letter} punya skor tetapi isinya kosong.";
                }

                continue;
            }

            if ($hasGap) {
                $errors[] = "Pilihan {$letter} terisi, tetapi ada pilihan kosong sebelumnya.";
            }

            if ($weight !== '' && (! ctype_digit($weight) || (int) $weight > self::MAX_WEIGHT)) {
                $errors[] = "Skor pilihan {$letter} harus angka 0 sampai " . self::MAX_WEIGHT . '.';
            }

            $options[] = ['body' => $body, 'image_id' => $imageId, 'weight' => (int) $weight];
        }

        if (count($options) < 2) {
            $errors[] = 'Minimal dua pilihan jawaban.';
        }

        return $options;
    }
}
