<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Support\RateLimiter;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /wp-json/ruang-lulus/v1/nama-pengguna?nama=... untuk memberi tahu di formulir daftar, sebelum dikirim,
 * apakah nama pengguna masih bisa dipakai. Keputusan akhirnya tetap di Registration::validate().
 */
final class UsernameApi
{
    private const string ROUTE = '/nama-pengguna';

    /** Longgar, karena satu kelas bisa mendaftar lewat WiFi sekolah yang sama. */
    private const int MAX_PER_HOUR = 600;

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, self::ROUTE, [
                'methods' => 'GET',
                'callback' => self::check(...),
                'permission_callback' => Registration::isOpen(...),
                'args' => [
                    'nama' => [
                        'type' => 'string',
                        'required' => true,
                        'maxLength' => 30,
                        'validate_callback' => 'rest_validate_request_arg',
                    ],
                ],
            ]);
        });
    }

    public static function url(): string
    {
        return rest_url(CatalogApi::NAMESPACE . self::ROUTE);
    }

    private static function check(WP_REST_Request $request): WP_REST_Response
    {
        if (RateLimiter::hit('cek-nama:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > self::MAX_PER_HOUR) {
            $response = new WP_REST_Response(null, 429);
        } else {
            $problem = Registration::usernameProblem((string) $request['nama']);
            $response = new WP_REST_Response([
                'boleh' => $problem === '',
                'pesan' => $problem === '' ? 'Nama pengguna ini bisa dipakai.' : $problem,
            ]);
        }

        $response->header('Cache-Control', 'no-store');

        return $response;
    }
}
