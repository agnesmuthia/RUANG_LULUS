<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use DateTimeImmutable;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Settings;
use WP_User;

/**
 * Aturan pendaftaran. Cukup nama pengguna dan kata sandi; email tidak diminta. Dewasa langsung aktif.
 * Di bawah 18 tahun: email persetujuan ke orang tua, dan akun aktif setelah orang tua menyetujui.
 */
final class Registration
{
    public const int MIN_PASSWORD_LENGTH = 6;

    /** Tanpa "@", supaya tidak pernah tertukar dengan alamat email akun lain. */
    public const string USERNAME_PATTERN = '[A-Za-z0-9][A-Za-z0-9._\-]{2,29}';

    private const array RESERVED = ['admin', 'administrator', 'root', 'pengelola', 'ruanglulus', 'ruang.lulus', 'support'];

    /** Pendaftaran ditutup sampai kebijakan privasi dan syarat layanan diterbitkan. */
    public static function isOpen(): bool
    {
        return get_privacy_policy_url() !== '' && self::termsUrl() !== '';
    }

    /** Kata sandi baru dibuat lewat tautan di email, jadi email pendaftar sudah terbukti miliknya. */
    public static function watchPasswordReset(): void
    {
        add_action('after_password_reset', static function (WP_User $user): void {
            if (AccountStatus::of($user->ID) === AccountStatus::PendingEmail) {
                self::confirmEmail($user);
            }
        });
    }

    public static function termsUrl(): string
    {
        $page = get_page_by_path('syarat-layanan');

        return $page?->post_status === 'publish' ? (string) get_permalink($page) : '';
    }

    /**
     * @param array{full_name: string, username: string, password: string, birth_date: string, guardian_email: string, goal: int, agree: bool} $data
     * @return array<string, string> Pesan kesalahan per kolom. Kosong berarti valid.
     */
    public static function validate(array $data): array
    {
        $errors = [];
        $nameLength = mb_strlen($data['full_name']);

        if ($nameLength < 2 || $nameLength > 60) {
            $errors['full_name'] = 'Isi nama 2 sampai 60 huruf.';
        } elseif (preg_match("/^[\p{L}\p{M}](?:[\p{L}\p{M} '’-]|\.(?=\s|$))*$/u", $data['full_name']) !== 1) {
            // Nama ikut tertulis di email untuk orang tua, jadi tidak boleh memuat alamat situs.
            $errors['full_name'] = 'Tulis nama dengan huruf saja. Beri spasi setelah titik, misalnya M. Rizky.';
        }

        $usernameProblem = self::usernameProblem($data['username'], $data['password']);

        if ($usernameProblem !== '') {
            $errors['username'] = $usernameProblem;
        }

        if (mb_strlen($data['password']) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'Kata sandi minimal ' . self::MIN_PASSWORD_LENGTH . ' karakter.';
        } elseif (strcasecmp($data['password'], $data['username']) === 0) {
            $errors['password'] = 'Kata sandi tidak boleh sama dengan nama pengguna.';
        }

        $age = self::age($data['birth_date']);

        if ($age === null || $age > 100) {
            $errors['birth_date'] = 'Isi tanggal lahir yang benar.';
        } elseif ($age < Settings::get('min_age')) {
            $errors['birth_date'] = sprintf(
                'Untuk saat ini akun hanya bisa dibuat mulai usia %d tahun.',
                Settings::get('min_age'),
            );
        } elseif ($age < Settings::ADULT_AGE) {
            if (! is_email($data['guardian_email'])) {
                $errors['guardian_email'] = 'Isi email orang tua atau wali karena usiamu di bawah 18 tahun.';
            }

            if (! in_array($data['goal'], array_column(Catalog::exams(), 'id'), true)) {
                $errors['goal'] = 'Pilih ujian yang ingin kamu siapkan. Pilihan ini kami tunjukkan kepada orang tuamu.';
            }
        }

        if (! $data['agree']) {
            $errors['agree'] = 'Centang persetujuan untuk melanjutkan.';
        }

        return $errors;
    }

    /**
     * Membuat akunnya. Anak yang salah menulis email orang tuanya cukup mendaftar lagi dengan nama pengguna
     * dan kata sandi yang sama.
     *
     * @param array{full_name: string, username: string, password: string, birth_date: string, guardian_email: string, goal: int, agree: bool} $data
     * @return ?array{user: WP_User, code: string, emailed: bool} Null bila akunnya gagal dibuat.
     */
    public static function register(array $data): ?array
    {
        $existing = get_user_by('login', $data['username']);
        $isMinor = self::age($data['birth_date']) < Settings::ADULT_AGE;

        if (self::usernameProblem($data['username'], $data['password']) !== '') {
            return null;
        }

        if ($existing instanceof WP_User) {
            self::delete($existing->ID);
        }

        $userId = wp_insert_user([
            'user_login' => $data['username'],
            // Alamat halaman penulis dibuat acak, supaya nama pengguna tidak muncul di URL mana pun.
            'user_nicename' => 'siswa-' . bin2hex(random_bytes(6)),
            'user_email' => '',
            'user_pass' => $data['password'],
            'display_name' => $data['full_name'],
            'first_name' => $data['full_name'],
            'nickname' => $data['full_name'],
            'role' => Roles::STUDENT,
            'meta_input' => [
                AccountStatus::META => ($isMinor ? AccountStatus::PendingGuardian : AccountStatus::Active)->value,
                'rl_birth_date' => $data['birth_date'],
                'rl_policy_accepted' => self::policyVersion(),
            ],
        ]);

        if (is_wp_error($userId)) {
            return null;
        }

        $user = new WP_User($userId);
        $code = RecoveryCode::issue($userId);
        Attribution::recordSignup($userId, $isMinor, isRepeated: $existing instanceof WP_User);

        if (! $isMinor) {
            return ['user' => $user, 'code' => $code, 'emailed' => true];
        }

        Profile::saveTargets($userId, [$data['goal']]);
        GuardianConsents::request($userId, $data['guardian_email'], self::policyVersion());

        return ['user' => $user, 'code' => $code, 'emailed' => Mailer::askGuardian($user, $data['guardian_email'])];
    }

    /**
     * Alasan sebuah nama pengguna tidak boleh dipakai, atau teks kosong bila boleh.
     * Akun yang masih menunggu wali bisa didaftarkan ulang dengan nama yang sama, tetapi hanya oleh yang tahu kata sandinya.
     */
    public static function usernameProblem(string $username, string $password = ''): string
    {
        if (preg_match('/^' . self::USERNAME_PATTERN . '$/D', $username) !== 1) {
            return 'Pakai 3 sampai 30 huruf atau angka tanpa spasi. Boleh titik, garis bawah, atau tanda minus.';
        }

        $taken = 'Nama pengguna ini sudah dipakai. Coba nama lain atau tambahkan angka.';
        $user = get_user_by('login', $username);

        if ($user instanceof WP_User) {
            $canRetry = $password !== ''
                && AccountStatus::of($user->ID) === AccountStatus::PendingGuardian
                && wp_check_password($password, $user->user_pass, $user->ID);

            return $canRetry ? '' : $taken;
        }

        $key = self::usernameKey($username);

        if (array_any(self::RESERVED, static fn (string $name): bool => self::usernameKey($name) === $key)) {
            return $taken;
        }

        return self::hasSimilarUsername($key)
            ? 'Nama pengguna ini terlalu mirip dengan yang sudah dipakai. Coba nama lain atau tambahkan angka.'
            : '';
    }

    /**
     * Bentuk dasar nama pengguna untuk menemukan yang serupa: huruf besar dan kecil dianggap sama, titik,
     * garis bawah, dan tanda minus diabaikan, serta angka 0 dan 1 disamakan dengan huruf yang mirip (o, l, i).
     * Jadi "Budi.Santoso", "budi_santoso", dan "bud1santos0" terhitung serupa.
     */
    public static function usernameKey(string $username): string
    {
        return strtr(strtolower($username), ['.' => '', '_' => '', '-' => '', '0' => 'o', '1' => 'l', 'i' => 'l']);
    }

    private static function hasSimilarUsername(string $key): bool
    {
        global $wpdb;

        // Urutan REPLACE harus menghasilkan bentuk yang sama dengan usernameKey().
        return $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$wpdb->users}
             WHERE REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(user_login), '.', ''), '_', ''), '-', ''), '0', 'o'), '1', 'l'), 'i', 'l') = %s
             LIMIT 1",
            $key,
        )) !== null;
    }

    public static function resend(WP_User $user): bool
    {
        return match (AccountStatus::of($user->ID)) {
            AccountStatus::PendingEmail => GuardianConsents::isApproved($user->ID) ? Mailer::accountApproved($user) : Mailer::verifyEmail($user),
            AccountStatus::PendingGuardian => Mailer::askGuardian(
                $user,
                (string) GuardianConsents::find($user->ID)?->guardian_email,
            ),
            AccountStatus::Active => true,
        };
    }

    /**
     * Dipanggil setelah siswa membuka tautan di emailnya dan mengetik kata sandinya, atau membuat kata sandi baru lewat email.
     * Kata sandi diminta supaya orang yang mendaftarkan email orang lain tidak ikut mendapat akses.
     */
    public static function confirmEmail(WP_User $user): AccountStatus
    {
        ActivationToken::Email->revoke($user->ID);

        $consent = GuardianConsents::find($user->ID);

        if ($consent !== null && $consent->status !== 'approved') {
            AccountStatus::PendingGuardian->saveFor($user->ID);
            Mailer::askGuardian($user, $consent->guardian_email);

            return AccountStatus::PendingGuardian;
        }

        AccountStatus::Active->saveFor($user->ID);

        return AccountStatus::Active;
    }

    /** Akun langsung menyala, supaya anak tidak perlu satu langkah lagi. Email anak tidak dibuktikan terpisah. */
    public static function approveByGuardian(WP_User $user): void
    {
        // Tokennya disimpan supaya tautan yang dibuka lagi bisa menjawab "sudah disetujui".
        GuardianConsents::approve($user->ID);
        AccountStatus::Active->saveFor($user->ID);
        ActivationToken::Email->revoke($user->ID);
        AuditLog::record('guardian_approved', 'user', $user->ID);
        Mailer::accountApproved($user);
    }

    public static function rejectByGuardian(WP_User $user): void
    {
        self::delete($user->ID);
        AuditLog::record('guardian_rejected');
    }

    public static function delete(int $userId): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';

        wp_delete_user($userId);
    }

    public static function age(string $birthDate): ?int
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate, wp_timezone());

        // Format ulang untuk menolak tanggal mustahil seperti 2010-02-31.
        if ($date === false || $date->format('Y-m-d') !== $birthDate || $date > current_datetime()) {
            return null;
        }

        return $date->diff(current_datetime())->y;
    }

    private static function policyVersion(): string
    {
        return (string) get_post_modified_time('Y-m-d H:i', true, (int) get_option('wp_page_for_privacy_policy'));
    }
}
