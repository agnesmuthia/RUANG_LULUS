<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Support\Settings;
use WordPress\AiClient\AiClient;

/**
 * Bawaannya mati. Kunci API tidak pernah disimpan plugin ini: tempatnya di Pengaturan > Connectors milik WordPress atau di wp-config.php.
 */
final class AssistantSettings
{
    private const string OPTION = 'rl_assistant';

    private const array DEFAULTS = [
        'enabled' => 0,
        'provider' => 'anthropic',
        'model' => 'claude-opus-5-6',
        // Dolar per satu juta token. Diisi admin dari halaman harga penyedianya.
        'price_in' => 0.0,
        'price_out' => 0.0,
        'monthly_usd' => 0.0,
        'daily' => 10,
        'min_age' => Settings::ADULT_AGE,
    ];

    /** @return array{enabled: int, provider: string, model: string, price_in: float, price_out: float, monthly_usd: float, daily: int, min_age: int} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    /** @return array<string, string> Penyedia yang plugin penghubungnya sudah aktif. */
    public static function providers(): array
    {
        if (! wp_supports_ai()) {
            return [];
        }

        $registry = AiClient::defaultRegistry();
        $names = [];

        foreach ($registry->getRegisteredProviderIds() as $id) {
            $names[$id] = $registry->getProviderClassName($id)::metadata()->getName();
        }

        return $names;
    }

    /** @return list<string> Hal yang harus dibereskan sebelum asisten bisa dinyalakan. */
    public static function missing(): array
    {
        $settings = self::all();
        $hasProvider = isset(self::providers()[$settings['provider']]);

        return array_values(array_filter([
            $hasProvider ? '' : 'Pasang dan aktifkan plugin penghubung untuk penyedia AI yang dipilih.',
            $hasProvider && AiClient::defaultRegistry()->getProviderRequestAuthentication($settings['provider']) === null ? 'Isi kunci API di Pengaturan > Connectors.' : '',
            $settings['model'] === '' ? 'Isi nama model.' : '',
            $settings['price_in'] > 0 && $settings['price_out'] > 0 ? '' : 'Isi harga model per satu juta token.',
            $settings['monthly_usd'] > 0 ? '' : 'Isi batas biaya per bulan.',
            self::isInPolicy() ? '' : 'Tambahkan penjelasan asisten ke Kebijakan Privasi, lalu lengkapi nama penyedianya.',
        ]));
    }

    /** Siswa harus bisa membaca ke mana tulisannya dikirim sebelum asisten dibuka. */
    private static function isInPolicy(): bool
    {
        $policy = (string) get_post((int) get_option('wp_page_for_privacy_policy'))?->post_content;

        return get_privacy_policy_url() !== '' && stripos($policy, 'asisten belajar AI') !== false && ! str_contains($policy, '[nama penyedia]');
    }

    public static function isOn(): bool
    {
        return self::all()['enabled'] === 1 && self::missing() === [];
    }

    /** Pengelola bisa mencoba lebih dulu, sebelum asisten dibuka untuk member. */
    public static function isAvailable(): bool
    {
        return self::isOn() || (Capability::ManageSettings->allowed() && self::missing() === []);
    }

    /** Biaya dalam sepersejuta dolar, dibulatkan ke atas. Harga per juta token sama dengan sepersejuta dolar per token. */
    public static function cost(int $inputTokens, int $outputTokens): int
    {
        ['price_in' => $in, 'price_out' => $out] = self::all();

        return (int) ceil($inputTokens * $in + $outputTokens * $out);
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        $number = static fn (string $key, float $max): float => round(max(0, min($max, (float) str_replace(',', '.', (string) ($input[$key] ?? '0')))), 4);

        update_option(self::OPTION, [
            'enabled' => 0,
            'provider' => sanitize_key($input['provider'] ?? '') ?: self::DEFAULTS['provider'],
            'model' => mb_substr((string) preg_replace('/[^A-Za-z0-9._:\/-]/', '', (string) ($input['model'] ?? '')), 0, 100),
            'price_in' => $number('price_in', 1000),
            'price_out' => $number('price_out', 1000),
            'monthly_usd' => $number('monthly_usd', 10000),
            'daily' => max(1, min(100, absint($input['daily'] ?? 10))),
            'min_age' => max(Settings::LOWEST_MIN_AGE, min(Settings::ADULT_AGE, absint($input['min_age'] ?? Settings::ADULT_AGE))),
        ], false);

        if (! empty($input['enabled']) && self::missing() === []) {
            update_option(self::OPTION, ['enabled' => 1] + self::all(), false);
        }
    }
}
