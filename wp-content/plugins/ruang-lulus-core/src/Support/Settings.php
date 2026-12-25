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
        // Kosong berarti memakai email administrator WordPress.
        'request_email' => '',
        'instagram' => 'agnst1',
        'operator_name' => '',
        'announcement' => '',
        'source_review_days' => 30,
        'free_daily_questions' => 20,
        'free_weekly_simulations' => 1,
        'free_bookmarks' => 10,
        // Dibuka penuh selama paket berbayar belum dijual.
        'free_full_explanations' => 1,
        // Semua materi gratis. Tanda member di dalam materi baru berlaku bila ini dimatikan.
        'lessons_open' => 1,
        // Pengecualian: materi SKB CPNS tetap khusus Premium dan Pro.
        'skb_members' => 1,
        'leaderboard_open' => 1,
        'google_verification' => '',
    ];

    /** @return array{min_age: int, contact_email: string, request_email: string, instagram: string, operator_name: string, announcement: string, source_review_days: int, free_daily_questions: int, free_weekly_simulations: int, free_bookmarks: int, free_full_explanations: int, lessons_open: int, skb_members: int, leaderboard_open: int, google_verification: string} */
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
            'request_email' => sanitize_email($input['request_email'] ?? ''),
            // Nama akun Instagram hanya berisi huruf, angka, titik, dan garis bawah.
            'instagram' => (string) preg_replace('/[^A-Za-z0-9._]/', '', (string) ($input['instagram'] ?? '')),
            'operator_name' => sanitize_text_field($input['operator_name'] ?? ''),
            'announcement' => sanitize_text_field($input['announcement'] ?? ''),
            'source_review_days' => max(1, min(365, absint($input['source_review_days'] ?? 30))),
            'free_daily_questions' => min(1000, absint($input['free_daily_questions'] ?? 20)),
            'free_weekly_simulations' => min(100, absint($input['free_weekly_simulations'] ?? 1)),
            'free_bookmarks' => min(1000, absint($input['free_bookmarks'] ?? 10)),
            'free_full_explanations' => empty($input['free_full_explanations']) ? 0 : 1,
            'lessons_open' => empty($input['lessons_open']) ? 0 : 1,
            'skb_members' => empty($input['skb_members']) ? 0 : 1,
            'leaderboard_open' => empty($input['leaderboard_open']) ? 0 : 1,
            // Admin boleh menempel seluruh tag dari Search Console. Yang disimpan hanya kodenya.
            'google_verification' => preg_match('/(?:content="|^)([A-Za-z0-9_-]{20,100})(?:"|$)/', trim((string) ($input['google_verification'] ?? '')), $match) === 1 ? $match[1] : '',
        ];
    }
}
