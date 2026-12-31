<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Front\Pages;

/** Server Key Midtrans disimpan di database situs, tidak pernah di kode. Pembelian bawaannya mati. */
final class PaymentSettings
{
    private const string OPTION = 'rl_payments';
    private const array DEFAULTS = [
        'enabled' => 0, 'midtrans_key' => '', 'midtrans_live' => 0, 'testers' => '',
    ];

    /** Kalimat bawaan Syarat Layanan yang harus diganti sebelum menerima pembayaran. */
    private const string OLD_TERMS = 'Saat ini semua layanan gratis';

    /** @return array{enabled: int, midtrans_key: string, midtrans_live: int, testers: string} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    /** @return list<PaymentMethod> Kosong berarti belum bisa memesan. Kunci mode uji hanya untuk penguji. */
    public static function methods(): array
    {
        $settings = self::all();

        // Kunci mode uji tidak pernah ditawarkan ke umum: pembayarannya palsu, tetapi paketnya sungguh terbuka.
        return $settings['midtrans_key'] !== '' && ($settings['midtrans_live'] || self::isTester()) ? [PaymentMethod::Midtrans] : [];
    }

    public static function hasReadyTerms(): bool
    {
        $terms = get_post(Pages::id('syarat-layanan'));

        return Registration::termsUrl() !== '' && ! str_contains((string) $terms?->post_content, self::OLD_TERMS);
    }

    /** @return list<string> Hal yang harus dibereskan sebelum pembelian dibuka. */
    public static function missing(): array
    {
        return array_values(array_filter([
            self::all()['midtrans_key'] === '' || ! self::all()['midtrans_live'] ? 'Isi Server Key produksi Midtrans dan centang Mode produksi.' : '',
            self::hasReadyTerms() ? '' : 'Terbitkan Syarat Layanan dan ganti kalimat "' . self::OLD_TERMS . '" dengan ketentuan pembayaran.',
        ]));
    }

    public static function isOpen(): bool
    {
        return self::all()['enabled'] && self::missing() === [];
    }

    /** Pengelola, atau akun yang nama pengguna atau emailnya didaftarkan sebagai penguji. */
    public static function isTester(): bool
    {
        if (Capability::ManageSettings->allowed()) {
            return true;
        }

        $user = wp_get_current_user();
        $testers = self::testers(self::all()['testers']);

        return array_any(
            [$user->user_login ?? '', $user->user_email ?? ''],
            static fn (string $name): bool => $name !== '' && in_array(strtolower($name), $testers, true),
        );
    }

    /** Selama pembelian tertutup, hanya penguji yang bisa memesan. */
    public static function canOrder(): bool
    {
        return self::isOpen() || self::isTester();
    }

    /** @return list<string> */
    private static function testers(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $name): string => strtolower(sanitize_user($name, true)),
            preg_split('/[\s,;]+/', $value) ?: [],
        )));
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input): void
    {
        update_option(self::OPTION, [
            'enabled' => 0,
            // Kunci tidak pernah dicetak kembali ke formulir, jadi isian kosong berarti tetap memakai yang lama.
            'midtrans_key' => empty($input['midtrans_hapus'])
                ? (mb_substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($input['midtrans_key'] ?? '')), 0, 80) ?: self::all()['midtrans_key'])
                : '',
            'midtrans_live' => empty($input['midtrans_live']) ? 0 : 1,
            'testers' => implode("\n", self::testers((string) ($input['testers'] ?? ''))),
        ], false);

        if (! empty($input['enabled']) && self::missing() === []) {
            update_option(self::OPTION, ['enabled' => 1] + self::all(), false);
        }
    }
}
