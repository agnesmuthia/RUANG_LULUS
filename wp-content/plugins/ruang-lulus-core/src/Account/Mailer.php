<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\Settings;
use WP_User;

/** Semua email akun. Dikirim sebagai teks biasa agar mudah lolos filter spam. */
final class Mailer
{
    public static function verifyEmail(WP_User $user): bool
    {
        $link = self::link(ActivationToken::Email, $user);

        return self::send($user->user_email, 'Aktifkan akun kamu', <<<TEXT
            Halo {$user->display_name},

            Terima kasih sudah mendaftar di RUANG LULUS. Buka tautan ini untuk memverifikasi email kamu:

            {$link}

            Tautan berlaku 3 hari. Kalau kamu tidak merasa mendaftar, abaikan email ini dan akunnya akan terhapus otomatis.
            TEXT);
    }

    public static function askGuardian(WP_User $user, string $guardianEmail): bool
    {
        $link = self::link(ActivationToken::Guardian, $user);
        $privacy = get_privacy_policy_url();
        $goals = implode(', ', array_column(Profile::targets($user->ID), 'name'));
        $goal = $goals === '' ? '' : "\n\nTujuan belajarnya: persiapan {$goals}.";
        $benefits = implode("\n", array_map(static fn (string $benefit): string => "- {$benefit}", GuardianConsents::BENEFITS));

        return self::send($guardianEmail, 'Persetujuan akun belajar anak Anda', <<<TEXT
            Bapak/Ibu,

            {$user->display_name} ingin membuat akun belajar di RUANG LULUS, tempat latihan persiapan ujian, dan menuliskan email ini sebagai email orang tua atau wali.{$goal}

            Manfaat akun ini untuk anak Anda:
            {$benefits}

            Karena usianya di bawah 18 tahun, akunnya baru aktif setelah Anda setuju. Lihat data yang kami simpan, lalu setujui atau tolak di sini:

            {$link}

            Kebijakan privasi: {$privacy}

            Tautan berlaku 3 hari. Bila Anda menolak atau tidak mengenal anak ini, pilih tolak dan datanya langsung dihapus. Bila tidak ada jawaban, akun terhapus otomatis.
            TEXT);
    }

    /** Kata sandi tidak pernah ditulis di email. Yang lupa memakai halaman lupa kata sandi. */
    public static function accountApproved(WP_User $user): bool
    {
        $link = self::link(ActivationToken::Email, $user);
        $reset = wp_lostpassword_url();

        return self::send($user->user_email, 'Akunmu sudah disetujui', <<<TEXT
            Halo {$user->display_name},

            Kabar baik, orang tua atau walimu sudah menyetujui akun RUANG LULUS milikmu.

            Nama pengguna (emailmu): {$user->user_email}
            Kata sandi: yang kamu buat saat mendaftar

            Masuk ke akunmu di sini:

            {$link}

            Lupa kata sandinya? Buat yang baru lewat email di sini:

            {$reset}

            Demi keamananmu, kami tidak menulis kata sandi di email. Jangan bagikan email ini kepada orang lain.
            TEXT);
    }

    public static function alreadyRegistered(WP_User $user): bool
    {
        $login = Pages::url('masuk');
        $reset = wp_lostpassword_url();

        return self::send($user->user_email, 'Kamu sudah punya akun', <<<TEXT
            Halo {$user->display_name},

            Ada yang mencoba mendaftar di RUANG LULUS memakai email ini, padahal akunnya sudah ada.

            Masuk: {$login}
            Lupa kata sandi: {$reset}

            Kalau itu bukan kamu, tidak ada yang perlu dilakukan.
            TEXT);
    }

    public static function paymentApproved(WP_User $user, string $package, string $code): bool
    {
        $link = Pages::url('dasbor');

        return self::send($user->user_email, "Paket {$package} sudah aktif", <<<TEXT
            Halo {$user->display_name},

            Pembayaran untuk pesanan {$code} sudah kami terima. Paket {$package} sekarang aktif.

            Lihat masa aktifnya dan mulai belajar di sini:

            {$link}
            TEXT);
    }

    public static function ebookReady(WP_User $user, string $title, string $code): bool
    {
        $link = Pages::url('e-book-saya');

        return self::send($user->user_email, "{$title} siap diunduh", <<<TEXT
            Halo {$user->display_name},

            Pembayaran untuk pesanan {$code} sudah kami terima. {$title} sekarang ada di akunmu.

            Masuk lalu unduh di sini:

            {$link}
            TEXT);
    }

    public static function weeklyReport(WP_User $user, string $period, string $summary, string $advice): bool
    {
        $link = Pages::url('laporan-belajar');
        $advice = $advice === '' ? '' : "\n\n{$advice}";

        return self::send($user->user_email, 'Laporan belajarmu pekan lalu', <<<TEXT
            Halo {$user->display_name},

            Ini ringkasan belajarmu untuk {$period}.

            {$summary}{$advice}

            Laporan lengkapnya, dan tombol untuk berhenti menerima email ini, ada di sini:

            {$link}
            TEXT);
    }

    public static function paymentRejected(WP_User $user, string $code, string $note, string $link): bool
    {
        $reason = $note !== '' ? "\n\nCatatan: {$note}" : '';

        return self::send($user->user_email, "Pembayaran {$code} belum ditemukan", <<<TEXT
            Halo {$user->display_name},

            Kami belum menemukan pembayaran untuk pesanan {$code}.{$reason}

            Periksa jumlah dan nama pengirimnya, lalu kabari kami lagi di sini:

            {$link}
            TEXT);
    }

    private static function link(ActivationToken $purpose, WP_User $user): string
    {
        return add_query_arg([
            'untuk' => $purpose->value,
            'akun' => $user->ID,
            'token' => $purpose->issue($user->ID),
        ], Pages::url('verifikasi'));
    }

    private static function send(string $to, string $subject, string $body): bool
    {
        $contact = Settings::get('contact_email');
        $footer = "\n\n--\nRUANG LULUS\n" . home_url('/') . ($contact !== '' ? "\nBantuan: {$contact}" : '');

        return wp_mail($to, "{$subject} | RUANG LULUS", $body . $footer);
    }
}
