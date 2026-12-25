<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Support\RateLimiter;

/** Halaman /e-book-saya/ dan pengiriman filenya. File selalu lewat PHP, setelah kepemilikannya diperiksa. */
final class Download
{
    private const int PER_DAY = 30;

    public static function register(): void
    {
        // Setelah AccountForms, yang mengalihkan pengunjung yang belum masuk.
        add_action('template_redirect', self::send(...), 6);
        add_shortcode('rl_ebook_saya', static fn (): string => is_user_logged_in()
            ? View::render('ebook-saya', ['owned' => Library::ownedBy(get_current_user_id()), 'included' => Library::includedWithPro(get_current_user_id())])
            : '');
    }

    public static function url(Ebook $ebook): string
    {
        return add_query_arg('unduh', $ebook->id, Pages::url('e-book-saya'));
    }

    private static function send(): void
    {
        if (! isset($_GET['unduh']) || ! Pages::is('e-book-saya')) {
            return;
        }

        $userId = get_current_user_id();
        $ebook = EbookRepository::find(absint($_GET['unduh']));

        if ($ebook === null || ! Library::canDownload($userId, $ebook)) {
            self::stop('E-book ini belum ada di akunmu.', 403);
        }

        $path = PrivateFiles::path($ebook->file);

        if ($path === null) {
            self::stop('File e-book ini sedang tidak tersedia. Kabari kami lewat halaman Hubungi kami, dan kami akan memperbaikinya.', 404);
        }

        if (RateLimiter::hit("unduh:{$userId}", DAY_IN_SECONDS) > self::PER_DAY) {
            self::stop('Kamu sudah mengunduh banyak file hari ini. Coba lagi besok.', 429);
        }

        Library::countDownload($userId, $ebook->id);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: ' . ($ebook->format() === 'EPUB' ? 'application/epub+zip' : 'application/pdf'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $ebook->slug . '.' . strtolower($ebook->format()) . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');
        readfile($path);
        exit;
    }

    private static function stop(string $message, int $code): never
    {
        wp_die(
            esc_html($message) . '<p><a href="' . esc_url(Pages::url('e-book-saya')) . '">Kembali ke E-book saya</a></p>',
            'RUANG LULUS',
            ['response' => $code],
        );
    }
}
