<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/** Isian singkat. Setiap jawaban sah disimpan sebagai satu baris pilihan, jadi penilaiannya sama dengan pilihan ganda. */
final class ShortAnswer
{
    public const string TYPE = 'short';
    public const int MAX_LENGTH = 100;
    public const int MAX_KEYS = 10;

    /** @return list<string> Beberapa jawaban sah dipisah tanda |. */
    public static function keys(string $text): array
    {
        return array_values(array_filter(array_map(self::tidy(...), explode('|', $text)), static fn (string $key): bool => $key !== ''));
    }

    public static function tidy(string $answer): string
    {
        return mb_substr(sanitize_text_field($answer), 0, self::MAX_LENGTH);
    }

    /** @param iterable<object> $options */
    public static function match(string $answer, iterable $options): ?int
    {
        $wanted = self::normalize($answer);

        foreach ($options as $option) {
            if ($wanted !== '' && self::normalize($option->body) === $wanted) {
                return (int) $option->id;
            }
        }

        return null;
    }

    /** Spasi dan huruf besar diabaikan. 1.024 sama dengan 1024, dan 1,5 sama dengan 1.5. */
    private static function normalize(string $answer): string
    {
        $answer = mb_strtolower((string) preg_replace('/\s+/u', '', $answer));

        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $answer) === 1) {
            $answer = str_replace('.', '', $answer);
        }

        return (string) preg_replace('/^(-?\d+),(\d+)$/', '$1.$2', $answer);
    }
}
