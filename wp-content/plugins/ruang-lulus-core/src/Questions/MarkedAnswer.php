<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/**
 * Jawaban yang terdiri dari beberapa tanda, untuk pilihan ganda kompleks dan benar/salah per pernyataan.
 *
 * Ditulis sebagai "12:1,15:0": nomor pilihan, lalu 1 bila dipilih atau dinyatakan benar.
 * Pilihan yang benar menyimpan poin soal, dan yang salah menyimpan 0. Bila semua tanda tepat, jawabannya menunjuk
 * salah satu pilihan yang benar, jadi penilaiannya sama dengan pilihan ganda dan isian.
 */
final class MarkedAnswer
{
    /** Hanya tanda untuk pilihan milik soal ini yang dipakai, supaya jawaban yang sama selalu tertulis sama. */
    public static function tidy(string $response, object $question): string
    {
        $isMultiple = QuestionType::from($question->type) === QuestionType::Multiple;
        $marks = self::read($response);
        $parts = [];

        foreach (self::ids($question) as $id) {
            if (isset($marks[$id]) && ($marks[$id] || ! $isMultiple)) {
                $parts[] = $id . ':' . (int) $marks[$id];
            }
        }

        return implode(',', $parts);
    }

    /** @return array<int, bool> Nomor pilihan => tandanya. */
    public static function read(string $response): array
    {
        preg_match_all('/(\d+):([01])/', $response, $matches, PREG_SET_ORDER);

        return array_map(static fn (string $mark): bool => $mark === '1', array_column($matches, 2, 1));
    }

    public static function match(string $response, object $question): ?int
    {
        $marks = self::read($response);
        $isMultiple = QuestionType::from($question->type) === QuestionType::Multiple;
        $isRight = array_all($question->options, static fn (object $option): bool
            => ($marks[(int) $option->id] ?? ($isMultiple ? false : null)) === ((int) $option->weight > 0));

        return $isRight ? (int) array_find($question->options, static fn (object $option): bool => (int) $option->weight > 0)->id : null;
    }

    /** @return list<int> */
    private static function ids(object $question): array
    {
        $ids = array_map(static fn (object $option): int => (int) $option->id, $question->options);
        sort($ids);

        return $ids;
    }
}
