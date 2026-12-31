<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Support\RateLimiter;
use WP_Error;
use WP_User;

/** Membatasi tebakan kata sandi dan menolak akun yang belum aktif. Berlaku juga untuk wp-login.php dan XML-RPC. */
final class LoginGuard
{
    private const int WINDOW = 15 * MINUTE_IN_SECONDS;
    private const int MAX_PER_ACCOUNT = 5;

    /** Longgar karena satu sekolah atau operator seluler bisa berbagi satu alamat IP. */
    private const int MAX_PER_IP = 60;

    public static function register(): void
    {
        add_filter('authenticate', self::check(...), 99, 2);
        add_filter('retrieve_password_notification_email', self::resetMail(...), 10, 4);
        add_action('user_profile_update_errors', self::allowNoEmail(...), 10, 3);
        add_action('wp_login_failed', self::countFailure(...), 10, 2);
        add_action('wp_login', static fn (string $login, WP_User $user) => self::clear($login, $user), 10, 2);
    }

    private static function check(WP_User|WP_Error|null $user, ?string $username): WP_User|WP_Error|null
    {
        if ((string) $username === '') {
            return $user;
        }

        if (
            RateLimiter::count(self::accountKey($username)) >= self::MAX_PER_ACCOUNT
            || RateLimiter::count(self::ipKey()) >= self::MAX_PER_IP
        ) {
            return new WP_Error('rl_locked', 'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.');
        }

        if ($user instanceof WP_User) {
            // Akun yang disetujui sebelum versi 0.21.2 masih menunggu tautan email. Kata sandinya sudah cocok, jadi diaktifkan.
            if (AccountStatus::of($user->ID) === AccountStatus::PendingEmail && GuardianConsents::isApproved($user->ID)) {
                AccountStatus::Active->saveFor($user->ID);
            }

            return match (AccountStatus::of($user->ID)) {
                AccountStatus::Active => $user,
                AccountStatus::PendingEmail => new WP_Error(
                    'rl_inactive',
                    'Akunmu belum aktif. Buka tautan di email yang kami kirim kepadamu.',
                ),
                AccountStatus::PendingGuardian => new WP_Error(
                    'rl_inactive',
                    'Akunmu menunggu persetujuan orang tua atau wali. Minta mereka membuka email dari kami.',
                ),
            };
        }

        // Pesan bawaan WordPress membedakan "email tidak ada" dan "sandi salah", yang membocorkan siapa yang terdaftar.
        if ($user instanceof WP_Error && self::isWrongCredentials($user)) {
            return new WP_Error('rl_credentials', 'Nama pengguna atau kata sandi salah.');
        }

        return $user;
    }

    /**
     * @param array{to: string, subject: string, message: string, headers: string} $mail
     * @return array{to: string, subject: string, message: string, headers: string}
     */
    private static function resetMail(array $mail, string $key, string $login, WP_User $user): array
    {
        $mail['to'] = self::resetRecipient($user);
        $link = network_site_url('wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode($login), 'login');
        $mail['subject'] = 'Ganti kata sandi | RUANG LULUS';
        $mail['message'] = "Halo {$user->display_name},\n\nUntuk membuat kata sandi baru akun {$login}, buka tautan ini:\n\n{$link}\n\n"
            . "Tautan berlaku satu hari. Kalau bukan kamu yang meminta, abaikan email ini.\n";

        return $mail;
    }

    /** Email akun sendiri, atau email orang tua yang sudah menyetujui. Kosong bila tidak ada. */
    public static function resetRecipient(WP_User $user): string
    {
        if ($user->user_email !== '') {
            return $user->user_email;
        }

        return GuardianConsents::isApproved($user->ID) ? (string) GuardianConsents::find($user->ID)?->guardian_email : '';
    }

    /** wp-admin mewajibkan email saat profil disimpan. Akun siswa memang boleh tanpa email. */
    private static function allowNoEmail(WP_Error $errors, bool $update, object $user): void
    {
        $saved = $update ? get_userdata((int) $user->ID) : false;

        if ($saved && $saved->user_email === '' && in_array(Roles::STUDENT, $saved->roles, true)) {
            $errors->remove('empty_email');
        }
    }

    private static function countFailure(string $username, WP_Error $error): void
    {
        if ($error->get_error_code() === 'rl_credentials') {
            RateLimiter::hit(self::accountKey($username), self::WINDOW);
            RateLimiter::hit(self::ipKey(), self::WINDOW);
        }
    }

    public static function clear(string $login, WP_User $user): void
    {
        RateLimiter::clear(self::accountKey($login));
        RateLimiter::clear(self::accountKey($user->user_email));
    }

    private static function isWrongCredentials(WP_Error $error): bool
    {
        return array_intersect(
            $error->get_error_codes(),
            ['invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo'],
        ) !== [];
    }

    private static function accountKey(string $username): string
    {
        return 'login:' . RateLimiter::clientIp() . ':' . mb_strtolower(trim($username));
    }

    private static function ipKey(): string
    {
        return 'login-ip:' . RateLimiter::clientIp();
    }
}
