<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Front\Pages;

/** Rekening dan QRIS disimpan di database situs, tidak pernah di kode. Bawaannya mati. */
final class PaymentSettings
{
    private const string OPTION = 'rl_payments';
    private const array DEFAULTS = [
        'enabled' => 0, 'bank_name' => 'BNI', 'bank_number' => '', 'bank_holder' => '', 'qris_id' => 0, 'check_time' => '',
        'midtrans_key' => '', 'midtrans_live' => 0, 'testers' => '',
    ];

    /** Kalimat bawaan Syarat Layanan yang harus diganti sebelum menerima pembayaran. */
    private const string OLD_TERMS = 'Saat ini semua layanan gratis';

    /** @return array{enabled: int, bank_name: string, bank_number: string, bank_holder: string, qris_id: int, check_time: string, midtrans_key: string, midtrans_live: int, testers: string} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    /** @return list<PaymentMethod> Cara bayar yang datanya sudah lengkap. Midtrans mode uji hanya untuk penguji. */
    public static function methods(): array
    {
        $methods = self::publicMethods();

        return self::all()['midtrans_key'] !== '' && ! self::all()['midtrans_live'] && self::isTester()
            ? [PaymentMethod::Midtrans, ...$methods]
            : $methods;
    }

    /** @return list<PaymentMethod> Yang boleh dipakai semua akun. */
    private static function publicMethods(): array
    {
        $settings = self::all();

        return array_values(array_filter(PaymentMethod::cases(), static fn (PaymentMethod $method): bool => match ($method) {
            // Kunci mode uji tidak pernah ditawarkan ke umum: pembayarannya palsu, tetapi paketnya sungguh terbuka.
            PaymentMethod::Midtrans => $settings['midtrans_key'] !== '' && $settings['midtrans_live'],
            PaymentMethod::Bank => $settings['bank_number'] !== '' && $settings['bank_holder'] !== '',
            PaymentMethod::Qris => $settings['qris_id'] > 0 && wp_get_attachment_image_url($settings['qris_id'], 'full') !== false,
        }));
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
            self::publicMethods() === [] ? 'Isi rekening bank, unggah QRIS, atau isi Midtrans mode produksi.' : '',
            self::hasReadyTerms() ? '' : 'Terbitkan Syarat Layanan dan ganti kalimat "' . self::OLD_TERMS . '" dengan ketentuan pembayaran.',
        ]));
    }

    public static function isOpen(): bool
    {
        return self::all()['enabled'] && self::missing() === [];
    }

    /** Pengelola, atau akun yang emailnya didaftarkan sebagai penguji. */
    public static function isTester(): bool
    {
        if (Capability::ManageSettings->allowed()) {
            return true;
        }

        $email = strtolower(wp_get_current_user()->user_email ?? '');

        return $email !== '' && in_array($email, self::emails(self::all()['testers']), true);
    }

    /** Selama pembelian tertutup, hanya penguji yang bisa memesan. */
    public static function canOrder(): bool
    {
        return self::isOpen() || self::isTester();
    }

    /** @return list<string> */
    private static function emails(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $email): string => strtolower(sanitize_email($email)),
            preg_split('/[\s,;]+/', $value) ?: [],
        )));
    }

    /** @param array<string, mixed> $input */
    public static function save(array $input, ?int $qrisId): void
    {
        $text = static fn (string $key, int $length): string => mb_substr(sanitize_text_field((string) ($input[$key] ?? '')), 0, $length);

        update_option(self::OPTION, [
            'enabled' => 0,
            'bank_name' => $text('bank_name', 40) ?: 'BNI',
            'bank_number' => mb_substr((string) preg_replace('/\D/', '', (string) ($input['bank_number'] ?? '')), 0, 25),
            'bank_holder' => $text('bank_holder', 80),
            'qris_id' => $qrisId ?? self::all()['qris_id'],
            'check_time' => $text('check_time', 80),
            // Kunci tidak pernah dicetak kembali ke formulir, jadi isian kosong berarti tetap memakai yang lama.
            'midtrans_key' => empty($input['midtrans_hapus'])
                ? (mb_substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($input['midtrans_key'] ?? '')), 0, 80) ?: self::all()['midtrans_key'])
                : '',
            'midtrans_live' => empty($input['midtrans_live']) ? 0 : 1,
            'testers' => implode("\n", self::emails((string) ($input['testers'] ?? ''))),
        ], false);

        if (! empty($input['enabled']) && self::missing() === []) {
            update_option(self::OPTION, ['enabled' => 1] + self::all(), false);
        }
    }
}
