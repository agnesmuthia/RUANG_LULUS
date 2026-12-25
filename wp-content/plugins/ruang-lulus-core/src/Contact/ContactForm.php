<?php

declare(strict_types=1);

namespace RuangLulus\Core\Contact;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Settings;

/** Formulir "Hubungi kami". Pesan disimpan dulu, baru dikirim ke email pengembang. */
final class ContactForm
{
    public const int MIN_LENGTH = 10;
    public const int MAX_LENGTH = 1000;

    private const string REPORT = '/^Soal ([A-Za-z0-9._-]{1,60}):/';

    /** Satu sekolah sering memakai satu alamat IP, jadi batasnya tidak terlalu ketat. */
    private const int PER_HOUR = 10;
    /** Lewat batas ini pesan tetap tersimpan, tetapi kotak masuk tidak ikut dibanjiri. */
    private const int EMAILS_PER_DAY = 50;

    public static function register(): void
    {
        // Setelah AccountForms, yang sudah memeriksa nonce dan menyiapkan pesan kesalahannya.
        add_action('template_redirect', self::handle(...), 6);
    }

    public static function recipient(): string
    {
        return Settings::get('request_email') ?: (string) get_option('admin_email');
    }

    /** Tautan "Laporkan soal ini". Kode soalnya sudah terisi, jadi siswa tinggal menulis bagian yang keliru. */
    public static function reportUrl(string $code): string
    {
        return add_query_arg(['perihal' => MessageKind::Correction->value, 'soal' => rawurlencode($code)], Pages::url('kontak'));
    }

    /** Awal pesan untuk kode soal dari alamat halaman, atau teks kosong bila kodenya tidak dikenal. */
    public static function reportOpening(string $code): string
    {
        return QuestionRepository::idByCode($code) > 0 ? "Soal {$code}: " : '';
    }

    /** Kode soal yang ditulis di awal laporan. */
    public static function reportedCode(string $message): string
    {
        return preg_match(self::REPORT, $message, $match) === 1 ? $match[1] : '';
    }

    private static function handle(): void
    {
        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || self::raw('rl_aksi') !== 'kontak'
            || ! wp_verify_nonce(self::raw('_rl_nonce'), 'rl_kontak')
        ) {
            return;
        }

        // Kolom jebakan yang tidak terlihat manusia. Bot yang mengisinya diberi kesan berhasil.
        if (self::raw('website') !== '') {
            self::done();
        }

        $message = trim(sanitize_textarea_field(self::raw('message')));
        $email = trim(self::raw('reply_email'));
        $kind = MessageKind::tryFrom(self::raw('kind'));
        $category = Catalog::find(absint(self::raw('exam')));
        $length = mb_strlen($message);
        // Kode soal terisi otomatis, jadi tidak ikut dihitung sebagai penjelasan.
        $written = mb_strlen(trim((string) preg_replace(self::REPORT, '', $message)));
        // Alamat halaman di situs ini boleh ditulis, misalnya untuk menunjukkan letak kesalahan.
        $outside = (string) preg_replace('~https?://(www\.)?' . preg_quote((string) wp_parse_url(home_url(), PHP_URL_HOST), '~') . '(?=[:/\s]|$)~i', '', $message);
        $errors = array_filter([
            'kind' => $kind === null ? 'Pilih salah satu perihal.' : '',
            'message' => match (true) {
                $written < self::MIN_LENGTH => 'Tulis sedikit lebih jelas, minimal ' . self::MIN_LENGTH . ' huruf.',
                $length > self::MAX_LENGTH => 'Paling panjang ' . self::MAX_LENGTH . " huruf. Sekarang {$length}.",
                preg_match('~https?://|www\.~i', $outside) === 1 => 'Tulis tanpa tautan ke situs lain. Jelaskan dengan kata-katamu sendiri.',
                default => '',
            },
            'reply_email' => $email !== '' && ! is_email($email) ? 'Alamat email ini belum lengkap. Perbaiki atau kosongkan saja.' : '',
        ]);

        if ($errors === [] && RateLimiter::hit('kontak:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > self::PER_HOUR) {
            $errors[''] = 'Terlalu banyak pesan dari jaringan ini. Coba lagi satu jam lagi.';
        }

        if ($errors !== []) {
            FormState::fail($errors, ['kind' => $kind->value ?? '', 'message' => $message, 'reply_email' => $email, 'exam' => (string) ($category->id ?? '')]);

            return;
        }

        $id = MessageRepository::add($kind, $category->id ?? 0, $message, $email);

        if (RateLimiter::hit('kontak:email', DAY_IN_SECONDS) <= self::EMAILS_PER_DAY && self::notify($kind, $category->name ?? '', $message, $email)) {
            MessageRepository::markEmailed($id);
        }

        self::done();
    }

    private static function notify(MessageKind $kind, string $exam, string $message, string $replyEmail): bool
    {
        $subject = $kind->label() . ($exam !== '' ? ": {$exam}" : '');
        $list = admin_url('admin.php?page=rl-pesan');
        $reply = $replyEmail !== '' ? "Balas ke: {$replyEmail}" : 'Pengirim tidak meninggalkan email.';

        return wp_mail(
            self::recipient(),
            $subject . ' | RUANG LULUS',
            "{$subject}\n\n{$message}\n\n{$reply}\n\nSemua pesan: {$list}",
            $replyEmail !== '' ? ["Reply-To: {$replyEmail}"] : [],
        );
    }

    private static function raw(string $key): string
    {
        $value = wp_unslash($_POST[$key] ?? '');

        return is_string($value) ? $value : '';
    }

    private static function done(): never
    {
        wp_safe_redirect(add_query_arg('info', 'terkirim', Pages::url('kontak')));
        exit;
    }
}
