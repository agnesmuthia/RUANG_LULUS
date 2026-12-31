<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

/**
 * Pengganti email untuk lupa kata sandi. Kodenya hanya ditampilkan sekali; yang disimpan hasil acaknya,
 * jadi pengelola pun tidak bisa membacanya.
 */
final class RecoveryCode
{
    private const string META = 'rl_recovery';

    /** Pendek supaya mudah disalin. Tebakan dibatasi per akun dan per jaringan di AccountForms. */
    private const int LENGTH = 6;

    /** Tanpa 0, O, 1, I, dan L, supaya tidak salah salin. */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** Membuat kode baru. Kode lama langsung tidak berlaku. */
    public static function issue(int $userId): string
    {
        $random = new \Random\Randomizer();
        $code = $random->getBytesFromString(self::ALPHABET, self::LENGTH);
        update_user_meta($userId, self::META, wp_hash_password(self::normalize($code)));

        return $code;
    }

    public static function matches(int $userId, string $code): bool
    {
        $hash = (string) get_user_meta($userId, self::META, true);

        return $hash !== '' && wp_check_password(self::normalize($code), $hash);
    }

    private static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
