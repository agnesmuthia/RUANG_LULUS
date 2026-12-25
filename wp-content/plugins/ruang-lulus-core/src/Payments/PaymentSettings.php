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
    ];

    /** Kalimat bawaan Syarat Layanan yang harus diganti sebelum menerima pembayaran. */
    private const string OLD_TERMS = 'Saat ini semua layanan gratis';

    /** @return array{enabled: int, bank_name: string, bank_number: string, bank_holder: string, qris_id: int, check_time: string} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    /** @return list<PaymentMethod> Cara bayar yang datanya sudah lengkap. */
    public static function methods(): array
    {
        $settings = self::all();

        return array_values(array_filter(PaymentMethod::cases(), static fn (PaymentMethod $method): bool => match ($method) {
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
            self::methods() === [] ? 'Isi rekening bank atau unggah QRIS.' : '',
            self::hasReadyTerms() ? '' : 'Terbitkan Syarat Layanan dan ganti kalimat "' . self::OLD_TERMS . '" dengan ketentuan pembayaran.',
        ]));
    }

    public static function isOpen(): bool
    {
        return self::all()['enabled'] && self::missing() === [];
    }

    /** Selama pembelian tertutup, hanya pengelola yang bisa mencoba halamannya. */
    public static function canOrder(): bool
    {
        return self::isOpen() || Capability::ManageSettings->allowed();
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
        ], false);

        if (! empty($input['enabled']) && self::missing() === []) {
            update_option(self::OPTION, ['enabled' => 1] + self::all(), false);
        }
    }
}
