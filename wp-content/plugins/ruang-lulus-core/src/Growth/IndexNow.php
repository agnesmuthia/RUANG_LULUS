<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

/**
 * Memberi tahu Bing, Yandex, dan mesin pencari lain yang memakai IndexNow tentang halaman yang baru atau berubah.
 * Google tidak ikut IndexNow. Google membaca /wp-sitemap.xml sendiri setelah situs terdaftar di Search Console.
 */
final class IndexNow
{
    private const string ENDPOINT = 'https://api.indexnow.org/indexnow';
    private const string KEY = 'rl_indexnow_key';
    private const string SENT = 'rl_indexnow_sent';
    private const int MAX_URLS = 10_000;

    /** Kunci ini memang harus bisa dibaca umum di /{kunci}.txt, sebagai bukti bahwa pengirimnya pemilik situs. */
    public static function key(): string
    {
        $key = (string) get_option(self::KEY, '');

        if ($key === '') {
            $key = bin2hex(random_bytes(16));
            update_option(self::KEY, $key);
        }

        return $key;
    }

    /**
     * @param list<SitePage> $pages
     * @return array{sent: int, note: string}
     */
    public static function submit(array $pages): array
    {
        if (! SiteAudit::isOnline() || ! get_option('blog_public')) {
            return ['sent' => 0, 'note' => 'Tidak dikirim, karena situs belum terbuka untuk mesin pencari.'];
        }

        $current = [];

        foreach ($pages as $page) {
            $current[$page->url] = $page->fingerprint();
        }

        $sent = (array) get_option(self::SENT, []);
        // Halaman yang sudah dihapus juga dikabarkan supaya hilang dari hasil pencarian.
        $urls = array_slice(array_keys(array_diff_assoc($current, $sent) + array_diff_key($sent, $current)), 0, self::MAX_URLS);

        if ($urls === []) {
            return ['sent' => 0, 'note' => 'Tidak ada halaman baru atau berubah.'];
        }

        $response = wp_remote_post(self::ENDPOINT, [
            'timeout' => 15,
            'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
            // Alamat situs tidak perlu ikut tertulis di nama pengirim.
            'user-agent' => 'WordPress',
            'body' => (string) wp_json_encode([
                'host' => wp_parse_url(home_url(), PHP_URL_HOST),
                'key' => self::key(),
                'keyLocation' => home_url('/' . self::key() . '.txt'),
                'urlList' => $urls,
            ]),
        ]);
        $code = (int) wp_remote_retrieve_response_code($response);

        if (! in_array($code, [200, 202], true)) {
            return ['sent' => 0, 'note' => 'Gagal terkirim (' . (is_wp_error($response) ? $response->get_error_message() : "kode {$code}") . '). Dicoba lagi pada pemeriksaan berikutnya.'];
        }

        update_option(self::SENT, $current, false);

        return ['sent' => count($urls), 'note' => 'Terkirim ke Bing dan mesin pencari lain yang memakai IndexNow.'];
    }
}
