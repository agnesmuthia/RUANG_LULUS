<?php

declare(strict_types=1);

namespace RuangLulus\Core\Requests;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Settings;

/** Formulir "Minta contoh soal". Permintaan disimpan dulu, baru dikirim ke email pengembang. */
final class RequestForm
{
    public const int MIN_LENGTH = 10;
    public const int MAX_LENGTH = 1000;

    /** Satu sekolah sering memakai satu alamat IP, jadi batasnya tidak terlalu ketat. */
    private const int PER_HOUR = 10;
    /** Lewat batas ini permintaan tetap tersimpan, tetapi kotak masuk tidak ikut dibanjiri. */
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

    private static function handle(): void
    {
        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || self::raw('rl_aksi') !== 'minta_soal'
            || ! wp_verify_nonce(self::raw('_rl_nonce'), 'rl_minta_soal')
        ) {
            return;
        }

        // Kolom jebakan yang tidak terlihat manusia. Bot yang mengisinya diberi kesan berhasil.
        if (self::raw('website') !== '') {
            self::done();
        }

        $message = trim(sanitize_textarea_field(self::raw('message')));
        $email = trim(self::raw('reply_email'));
        $category = Catalog::find(absint(self::raw('exam')));
        $length = mb_strlen($message);
        $errors = array_filter([
            'message' => match (true) {
                $length < self::MIN_LENGTH => 'Jelaskan tipe soalnya, minimal ' . self::MIN_LENGTH . ' huruf.',
                $length > self::MAX_LENGTH => 'Paling panjang ' . self::MAX_LENGTH . " huruf. Sekarang {$length}.",
                preg_match('~https?://|www\.~i', $message) === 1 => 'Tulis tanpa tautan. Jelaskan tipe soalnya dengan kata-katamu sendiri.',
                default => '',
            },
            'reply_email' => $email !== '' && ! is_email($email) ? 'Alamat email ini belum lengkap. Perbaiki atau kosongkan saja.' : '',
        ]);

        if ($errors === [] && RateLimiter::hit('minta-soal:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > self::PER_HOUR) {
            $errors[''] = 'Terlalu banyak permintaan dari jaringan ini. Coba lagi satu jam lagi.';
        }

        if ($errors !== []) {
            FormState::fail($errors, ['message' => $message, 'reply_email' => $email, 'exam' => (string) ($category->id ?? '')]);

            return;
        }

        $id = RequestRepository::add($category->id ?? 0, $message, $email);

        if (RateLimiter::hit('minta-soal:email', DAY_IN_SECONDS) <= self::EMAILS_PER_DAY && self::notify($category->name ?? 'Ujian lain', $message, $email)) {
            RequestRepository::markEmailed($id);
        }

        self::done();
    }

    private static function notify(string $exam, string $message, string $replyEmail): bool
    {
        $list = admin_url('admin.php?page=rl-permintaan');
        $reply = $replyEmail !== '' ? "Balas ke: {$replyEmail}" : 'Pengirim tidak meninggalkan email.';

        return wp_mail(
            self::recipient(),
            "Permintaan contoh soal: {$exam} | RUANG LULUS",
            "Ujian: {$exam}\n\n{$message}\n\n{$reply}\n\nSemua permintaan: {$list}",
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
        wp_safe_redirect(add_query_arg('info', 'terkirim', Pages::url('minta-soal')));
        exit;
    }
}
