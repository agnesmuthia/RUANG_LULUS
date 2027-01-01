<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\Settings;
use WP_User;

/**
 * Semua email akun. Dikirim sebagai teks biasa agar mudah lolos filter spam. Yang meminta orang
 * menekan sesuatu untuk membuka akun juga punya versi bertombol, dengan teks biasa sebagai cadangan.
 */
final class Mailer
{
    public static function verifyEmail(WP_User $user): bool
    {
        $link = self::link(ActivationToken::Email, $user);

        return self::send($user->user_email, 'Aktifkan akun kamu', <<<TEXT
            Halo {$user->display_name},

            Terima kasih sudah mendaftar di RUANG LULUS. Buka tautan ini untuk memverifikasi email kamu:

            {$link}

            Kalau kamu tidak merasa mendaftar, abaikan email ini dan akunnya akan terhapus otomatis.
            TEXT, ['VERIFIKASI', $link]);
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

            {$user->display_name} (nama pengguna: {$user->user_login}) ingin membuat akun belajar di RUANG LULUS, tempat latihan persiapan ujian, dan menuliskan email ini sebagai email orang tua atau wali.{$goal}

            Manfaat akun ini untuk anak Anda:
            {$benefits}

            Karena usianya di bawah 18 tahun, akunnya baru aktif setelah Anda setuju. Lihat data yang kami simpan, lalu setujui atau tolak di sini:

            {$link}

            Kebijakan privasi: {$privacy}

            Bila Anda menolak atau tidak mengenal anak ini, pilih tolak dan datanya langsung dihapus. Bila tidak ada jawaban, akun terhapus otomatis.
            TEXT, ['VERIFIKASI', $link]);
    }

    /** Untuk akun yang punya email dikirim ke pemiliknya; selain itu ke orang tua yang baru menyetujui. */
    public static function accountApproved(WP_User $user): bool
    {
        $link = Pages::url('masuk');
        $reset = Pages::url('masuk') . '?lupa=1';
        $isOwn = $user->user_email !== '';
        $to = $isOwn ? $user->user_email : (string) GuardianConsents::find($user->ID)?->guardian_email;
        $opening = $isOwn
            ? "Halo {$user->display_name},\n\nKabar baik, orang tua atau walimu sudah menyetujui akun RUANG LULUS milikmu."
            : "Bapak/Ibu,\n\nTerima kasih. Akun RUANG LULUS milik {$user->display_name} sudah aktif. Tolong kabari anak Anda.";

        return self::send($to, 'Akun sudah disetujui', <<<TEXT
            {$opening}

            Nama pengguna: {$user->user_login}
            Kata sandi: yang dibuat saat mendaftar

            Masuk di sini:

            {$link}

            Lupa kata sandinya? Pakai kode pemulihan yang tampil saat mendaftar:

            {$reset}

            Demi keamanan, kami tidak menulis kata sandi di email.
            TEXT, ['MASUK', $link]);
    }

    public static function confirmRecoveryEmail(WP_User $user, string $email, string $token): bool
    {
        $link = add_query_arg(['untuk' => 'email-baru', 'akun' => $user->ID, 'token' => $token], Pages::url('verifikasi'));

        return self::send($email, 'Konfirmasi emailmu', <<<TEXT
            Halo {$user->display_name},

            Buka tautan ini untuk memakai email ini sebagai cara ganti kata sandi akun {$user->user_login}:

            {$link}

            Tautan berlaku satu hari. Kalau kamu tidak merasa meminta, abaikan email ini.
            TEXT, ['KONFIRMASI', $link]);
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

    public static function newsletterConfirm(string $email, string $link): bool
    {
        return self::send($email, 'Konfirmasi newsletter', <<<TEXT
            Halo,

            Seseorang, mungkin kamu, meminta kabar dan tips belajar dari RUANG LULUS dikirim ke alamat ini. Konfirmasi di sini:

            {$link}

            Kalau bukan kamu, abaikan email ini dan tidak ada yang akan dikirim lagi.
            TEXT, ['KONFIRMASI', $link]);
    }

    public static function newsletter(string $email, string $subject, string $body, string $unsubscribe): bool
    {
        return self::send($email, $subject, "{$body}\n\nTidak ingin menerima lagi? Berhenti di sini:\n{$unsubscribe}");
    }

    private static function link(ActivationToken $purpose, WP_User $user): string
    {
        return add_query_arg([
            'untuk' => $purpose->value,
            'akun' => $user->ID,
            'token' => $purpose->issue($user->ID),
        ], Pages::url('verifikasi'));
    }

    /** @param ?array{string, string} $button Tulisan dan alamat tombol. Alamatnya harus ada di satu baris sendiri dalam $body. */
    private static function send(string $to, string $subject, string $body, ?array $button = null): bool
    {
        // Akun tanpa email memang tidak dikirimi apa pun.
        if ($to === '') {
            return false;
        }

        $contact = Settings::get('contact_email');
        $footer = "\n\n--\nRUANG LULUS\n" . home_url('/') . ($contact !== '' ? "\nBantuan: {$contact}" : '');

        $subject = "{$subject} | RUANG LULUS";
        $text = $body . $footer;

        if ($button === null) {
            return wp_mail($to, $subject, $text);
        }

        $fallback = static function (object $mailer) use ($text): void {
            $mailer->AltBody = $text;
        };
        add_action('phpmailer_init', $fallback);
        $isSent = wp_mail($to, $subject, self::html($text, ...$button), ['Content-Type: text/html; charset=UTF-8']);
        remove_action('phpmailer_init', $fallback);

        return $isSent;
    }

    /** Tombol ditulis dengan tabel dan gaya sebaris, karena itu yang dipahami aplikasi email. */
    private static function html(string $text, string $label, string $link): string
    {
        $url = esc_url($link);
        $button = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0"><tr><td bgcolor="#1d4ed8" style="border-radius:10px">'
            . '<a href="' . $url . '" style="display:inline-block;padding:18px 48px;font-size:22px;font-weight:bold;color:#ffffff;text-decoration:none">' . esc_html($label) . '</a></td></tr></table>'
            . '<p style="font-size:13px;color:#555555">Tombol tidak bisa ditekan? Buka tautan ini:<br><a href="' . $url . '" style="word-break:break-all">' . esc_html($link) . '</a></p>';
        [$before, $after] = [...explode($link, $text, 2), ''];
        // Hanya alamat web yang dijadikan tautan; alamat email dibiarkan apa adanya.
        $paragraphs = static fn (string $part): string => nl2br((string) preg_replace('~https?://[^\s<]+~', '<a href="$0">$0</a>', esc_html(trim($part))), false);

        return '<!doctype html><html><body style="margin:0;padding:24px;font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#17195C">'
            . '<div style="max-width:560px">' . $paragraphs($before) . $button . '<p>' . $paragraphs($after) . '</p></div></body></html>';
    }
}
