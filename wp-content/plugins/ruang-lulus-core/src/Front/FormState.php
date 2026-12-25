<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

/** Hasil pemrosesan formulir pada permintaan ini: pesan kesalahan dan isian lama untuk ditampilkan kembali. */
final class FormState
{
    /** @var array<string, string> */
    private static array $errors = [];

    /** @var array<string, string> */
    private static array $old = [];

    /**
     * @param array<string, string> $errors Kunci '' berarti pesan umum di atas formulir.
     * @param array<string, string> $old Jangan pernah memasukkan kata sandi.
     */
    public static function fail(array $errors, array $old = []): void
    {
        self::$errors = $errors;
        self::$old = $old;
    }

    /** Menampilkan lagi isian tanpa menandai kesalahan, misalnya saat voucher dicoba. @param array<string, string> $old */
    public static function keep(array $old): void
    {
        self::$old = $old;
    }

    public static function error(string $field = ''): string
    {
        return self::$errors[$field] ?? '';
    }

    public static function hasErrors(): bool
    {
        return self::$errors !== [];
    }

    public static function old(string $field): string
    {
        return self::$old[$field] ?? '';
    }
}
