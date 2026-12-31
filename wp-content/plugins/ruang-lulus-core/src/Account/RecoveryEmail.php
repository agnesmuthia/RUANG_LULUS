<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use WP_User;

/**
 * Email opsional untuk ganti kata sandi. Baru disimpan setelah tautan di email itu dibuka dan kata sandi
 * akunnya diketik, supaya salah tulis tidak menyerahkan akun ke orang lain.
 */
final class RecoveryEmail
{
    private const string META = '_rl_email_baru';

    public static function request(WP_User $user, string $email): bool
    {
        $token = bin2hex(random_bytes(32));
        update_user_meta($user->ID, self::META, ['email' => $email, 'hash' => hash('sha256', $token), 'expires' => time() + DAY_IN_SECONDS]);

        return Mailer::confirmRecoveryEmail($user, $email, $token);
    }

    /** Email yang menunggu dikonfirmasi, hanya bila tokennya cocok dan belum lewat sehari. */
    public static function pending(int $userId, string $token): ?string
    {
        $stored = get_user_meta($userId, self::META, true);

        return is_array($stored) && $stored['expires'] > time() && hash_equals($stored['hash'], hash('sha256', $token))
            ? $stored['email']
            : null;
    }

    /** Gagal bila email itu sudah dipakai akun lain. */
    public static function save(int $userId, string $email): bool
    {
        delete_user_meta($userId, self::META);
        $owner = email_exists($email);

        return ($owner === false || $owner === $userId)
            && ! is_wp_error(wp_update_user(['ID' => $userId, 'user_email' => $email]));
    }
}
