<?php

declare(strict_types=1);

namespace RuangLulus\Core\Marketing;

use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Support\RateLimiter;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Menghubungkan pembelian dengan iklan yang mendatangkannya.
 *
 * Peramban pengunjung hanya menyimpan kode iklannya, tanpa nomor pengenal, selama 30 hari. Akun di bawah 18 tahun
 * ikut dihitung jumlahnya, tetapi asal iklannya tidak ditulis di akunnya. Selama belum ada iklan yang dibuat, tidak ada cookie.
 */
final class Attribution
{
    public const string COOKIE = 'rl_iklan';
    public const int WINDOW_DAYS = 30;

    private const string META = 'rl_campaign';
    /** Longgar, karena banyak pengunjung seluler memakai satu alamat IP. */
    private const int MAX_PER_HOUR = 300;

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, '/kunjungan', [
                'methods' => 'POST',
                'callback' => self::visit(...),
                'permission_callback' => '__return_true',
                'args' => ['kode' => ['type' => 'string', 'required' => true, 'maxLength' => 40]],
            ]);
        });
        // Dicatat lewat JavaScript, karena halaman dari cache hosting tidak sampai ke PHP.
        add_action('wp_enqueue_scripts', static function (): void {
            if (Campaigns::exist()) {
                wp_enqueue_script_module('rl-kunjungan', plugins_url('assets/kunjungan.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/kunjungan.js'));
            }
        });
        add_filter('script_module_data_rl-kunjungan', static fn (array $data): array => $data + ['alamat' => rest_url(CatalogApi::NAMESPACE . '/kunjungan')]);
    }

    /** Klik terakhir yang dipakai. Tanpa cookie, asal akunnya yang dipakai selama pendaftarannya belum lewat 30 hari. */
    public static function campaignFor(int $userId): int
    {
        $campaign = self::fromCookie();

        if ($campaign !== null) {
            return (int) $campaign->id;
        }

        $user = get_userdata($userId);
        $isRecent = $user !== false && strtotime("{$user->user_registered} UTC") > time() - self::WINDOW_DAYS * DAY_IN_SECONDS;

        return $isRecent ? (int) (Campaigns::find((int) get_user_meta($userId, self::META, true))->id ?? 0) : 0;
    }

    /** Pendaftaran ulang dengan email yang sama tidak menambah jumlah pendaftar. */
    public static function recordSignup(int $userId, bool $isMinor, bool $isRepeated): void
    {
        $campaign = self::fromCookie();

        if ($campaign === null) {
            return;
        }

        $isRepeated || Campaigns::countSignup((int) $campaign->id);
        $isMinor || update_user_meta($userId, self::META, (int) $campaign->id);
    }

    /** Nama iklan untuk ekspor data pribadi. */
    public static function originOf(int $userId): string
    {
        return Campaigns::find((int) get_user_meta($userId, self::META, true))->name ?? '';
    }

    /** Satu peramban dihitung satu kali per iklan selama 30 hari. Jawabannya selalu sama, dikenal atau tidak kodenya. */
    private static function visit(WP_REST_Request $request): WP_REST_Response
    {
        $campaign = Campaigns::findByCode((string) $request['kode']);

        if ($campaign !== null && RateLimiter::hit('kunjungan:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) <= self::MAX_PER_HOUR) {
            if (self::fromCookie()?->id !== $campaign->id) {
                Campaigns::countVisit((int) $campaign->id);
            }

            setcookie(self::COOKIE, $campaign->code, [
                'expires' => time() + self::WINDOW_DAYS * DAY_IN_SECONDS,
                'path' => COOKIEPATH ?: '/',
                'domain' => (string) COOKIE_DOMAIN,
                'secure' => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return new WP_REST_Response(null, 204);
    }

    private static function fromCookie(): ?object
    {
        $code = $_COOKIE[self::COOKIE] ?? '';

        return is_string($code) && $code !== '' && Campaigns::exist() ? Campaigns::findByCode($code) : null;
    }
}
