<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use WP_Error;
use WP_REST_Request;

/** Menutup pintu bawaan WordPress yang tidak dipakai situs ini dan memasang header keamanan. */
final class Hardening
{
    public static function register(): void
    {
        add_filter('rest_pre_dispatch', self::guardRest(...), 10, 3);
        add_action('template_redirect', self::closeAuthors(...), 0);
        add_action('send_headers', self::headers(...));
        // Tim memakai wp-admin, jadi masuk lewat XML-RPC tidak diperlukan dan sering dipakai untuk menebak kata sandi.
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', static fn (array $methods): array => array_diff_key($methods, ['pingback.ping' => 1, 'pingback.extensions.getPingbacks' => 1, 'system.multicall' => 1]));
        add_filter('wp_headers', static fn (array $headers): array => array_diff_key($headers, ['X-Pingback' => 1]));
        add_filter('the_generator', '__return_empty_string');
    }

    /** Daftar pengguna memuat nama masuk admin, dan daftar media memuat gambar soal berbayar. */
    private static function guardRest(mixed $result, mixed $server, WP_REST_Request $request): mixed
    {
        $capability = match (true) {
            preg_match('~^/wp/v2/users(/|$)~i', $request->get_route()) === 1 => 'edit_posts',
            preg_match('~^/wp/v2/media(/|$)~i', $request->get_route()) === 1 => 'upload_files',
            default => null,
        };

        return $result === null && $capability !== null && ! current_user_can($capability)
            ? new WP_Error('rest_forbidden', 'Daftar ini hanya untuk pengelola situs.', ['status' => rest_authorization_required_code()])
            : $result;
    }

    /** Tanpa ini, /?author=1 mengalihkan ke alamat yang memuat nama masuk admin. */
    private static function closeAuthors(): void
    {
        if (is_author() || (isset($_GET['author']) && ! is_admin())) {
            global $wp_query;

            $wp_query->set_404();
            status_header(404);
            nocache_headers();
            remove_action('template_redirect', 'redirect_canonical');
        }
    }

    private static function headers(): void
    {
        header('X-Content-Type-Options: nosniff');
        // Halaman tidak boleh ditempel di situs lain untuk mengelabui klik. Editor WordPress tetap bisa menampilkannya.
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header_remove('X-Powered-By');
    }
}
