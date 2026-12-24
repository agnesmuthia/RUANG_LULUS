<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

/** Pengaturan yang bisa diubah admin tanpa menyentuh kode. */
final class Settings
{
    public const string OPTION = 'rl_settings';

    /** PP Tunas membatasi akun anak di bawah 13 tahun pada produk yang dirancang khusus untuk anak. */
    public const int LOWEST_MIN_AGE = 13;

    public const int ADULT_AGE = 18;

    private const array DEFAULTS = [
        'min_age' => 13,
        'contact_email' => '',
        'instagram' => 'agnst1',
        'operator_name' => '',
        'announcement' => '',
        'source_review_days' => 30,
    ];

    /** @return array{min_age: int, contact_email: string, instagram: string, operator_name: string, announcement: string, source_review_days: int} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /**
     * @param mixed $input
     * @return array<string, mixed>
     */
    public static function sanitize(mixed $input): array
    {
        $input = (array) $input;

        return [
            'min_age' => max(self::LOWEST_MIN_AGE, min(self::ADULT_AGE, absint($input['min_age'] ?? 0))),
            'contact_email' => sanitize_email($input['contact_email'] ?? ''),
            // Nama akun Instagram hanya berisi huruf, angka, titik, dan garis bawah.
            'instagram' => (string) preg_replace('/[^A-Za-z0-9._]/', '', (string) ($input['instagram'] ?? '')),
            'operator_name' => sanitize_text_field($input['operator_name'] ?? ''),
            'announcement' => sanitize_text_field($input['announcement'] ?? ''),
            'source_review_days' => max(1, min(365, absint($input['source_review_days'] ?? 30))),
        ];
    }
}
