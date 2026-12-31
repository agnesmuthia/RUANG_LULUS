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
 * Aturan pendaftaran. Dewasa: verifikasi email, lalu aktif.
 * Di bawah 18 tahun: email persetujuan ke orang tua, lalu email "disetujui" ke anak yang tautannya mengaktifkan akun.
 */
final class Registration
{
    public const int MIN_PASSWORD_LENGTH = 6;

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
     * @param array{full_name: string, email: string, password: string, birth_date: string, guardian_email: string, goal: int, agree: bool} $data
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

        if (! is_email($data['email'])) {
            $errors['email'] = 'Alamat email belum benar. Contoh: nama@gmail.com';
        }

        if (mb_strlen($data['password']) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'Kata sandi minimal ' . self::MIN_PASSWORD_LENGTH . ' karakter.';
        } elseif (strcasecmp($data['password'], $data['email']) === 0) {
            $errors['password'] = 'Kata sandi tidak boleh sama dengan email.';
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
            } elseif (strcasecmp($data['guardian_email'], $data['email']) === 0) {
                $errors['guardian_email'] = 'Email wali harus berbeda dari emailmu.';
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
     * Hasilnya selalu sama di mata pengunjung, sehingga orang lain tidak bisa menebak email siapa yang terdaftar.
     *
     * @param array{full_name: string, email: string, password: string, birth_date: string, guardian_email: string, goal: int, agree: bool} $data
     */
    public static function register(array $data): bool
    {
        $existing = get_user_by('email', $data['email']);
        $isMinor = self::age($data['birth_date']) < Settings::ADULT_AGE;

        if ($existing instanceof WP_User) {
            if (AccountStatus::of($existing->ID) === AccountStatus::Active) {
                return Mailer::alreadyRegistered($existing);
            }

            // Mendaftar ulang dengan penerima email yang sama: akunnya diperbarui, supaya tautan yang sudah terkirim tetap bisa dibuka.
            if (self::hasSameRecipient($existing->ID, $isMinor, $data['guardian_email'])) {
                return self::renew($existing->ID, $data, $isMinor);
            }

            // Email belum terbukti milik siapa pun, jadi pendaftaran terbaru menggantikan yang lama.
            // Anak yang salah menulis email orang tuanya juga cukup mendaftar lagi.
            self::delete($existing->ID);
        }

        $userId = wp_insert_user([
            // Nama pengguna acak supaya nama asli atau email tidak muncul di URL mana pun.
            'user_login' => 'siswa_' . bin2hex(random_bytes(6)),
            'user_email' => $data['email'],
            'user_pass' => $data['password'],
            'display_name' => $data['full_name'],
            'first_name' => $data['full_name'],
            'role' => Roles::STUDENT,
            'meta_input' => [
                AccountStatus::META => ($isMinor ? AccountStatus::PendingGuardian : AccountStatus::PendingEmail)->value,
                'rl_birth_date' => $data['birth_date'],
                'rl_policy_accepted' => self::policyVersion(),
            ],
        ]);

        if (is_wp_error($userId)) {
            return false;
        }

        $user = new WP_User($userId);
        Attribution::recordSignup($userId, $isMinor, isRepeated: $existing instanceof WP_User);

        if (! $isMinor) {
            return Mailer::verifyEmail($user);
        }

        Profile::saveTargets($userId, [$data['goal']]);
        GuardianConsents::request($userId, $data['guardian_email'], self::policyVersion());

        return Mailer::askGuardian($user, $data['guardian_email']);
    }

    private static function hasSameRecipient(int $userId, bool $isMinor, string $guardianEmail): bool
    {
        $consent = GuardianConsents::find($userId);

        return $isMinor
            ? $consent !== null && $consent->status !== 'approved' && strcasecmp($consent->guardian_email, $guardianEmail) === 0
            : $consent === null;
    }

    /** @param array{full_name: string, password: string, birth_date: string, goal: int} $data */
    private static function renew(int $userId, array $data, bool $isMinor): bool
    {
        // Tidak lewat wp_update_user untuk kata sandi, supaya tidak ada email "kata sandi diubah".
        wp_set_password($data['password'], $userId);
        wp_update_user(['ID' => $userId, 'display_name' => $data['full_name'], 'first_name' => $data['full_name']]);
        update_user_meta($userId, 'rl_birth_date', $data['birth_date']);
        update_user_meta($userId, 'rl_policy_accepted', self::policyVersion());

        if ($isMinor) {
            Profile::saveTargets($userId, [$data['goal']]);
        }

        clean_user_cache($userId);

        return self::resend(new WP_User($userId));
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
