<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/** Bentuk soal. Nilainya disimpan di database, sedangkan input() adalah tulisan di kolom tipe pada CSV dan formulir. */
enum QuestionType: string
{
    case Single = 'single';
    case Weighted = 'weighted';
    case Short = 'short';
    case Multiple = 'multiple';
    case Statements = 'statements';

    /** @return list<self> Bentuk yang dipilih penulis soal. Soal berbobot dikenali sendiri dari skornya. */
    public static function choices(): array
    {
        return [self::Single, self::Multiple, self::Statements, self::Short];
    }

    /** Kosong berarti pilihan ganda biasa, supaya file lama tetap terbaca. */
    public static function fromInput(string $input): ?self
    {
        return $input === '' ? self::Single : array_find(self::choices(), static fn (self $type): bool => $type->input() === $input);
    }

    public function input(): string
    {
        return match ($this) {
            self::Single, self::Weighted => 'pilihan',
            self::Short => 'isian',
            self::Multiple => 'kompleks',
            self::Statements => 'benar_salah',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Pilihan ganda',
            self::Weighted => 'Pilihan ganda berbobot',
            self::Short => 'Isian singkat',
            self::Multiple => 'Pilihan ganda kompleks, jawaban lebih dari satu',
            self::Statements => 'Benar atau salah untuk setiap pernyataan',
        };
    }

    /** Petunjuk di atas pilihan. Kosong bila bentuknya sudah jelas. */
    public function hint(): string
    {
        return match ($this) {
            self::Multiple => 'Pilih semua jawaban yang tepat. Nilainya didapat bila pilihanmu tepat semua.',
            self::Statements => 'Tentukan benar atau salah untuk setiap pernyataan. Nilainya didapat bila semuanya tepat.',
            default => '',
        };
    }

    /** Siswa menandai beberapa bagian sekaligus. */
    public function hasMarks(): bool
    {
        return $this === self::Multiple || $this === self::Statements;
    }
}
