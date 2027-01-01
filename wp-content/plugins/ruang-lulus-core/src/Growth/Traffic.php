<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\RateLimiter;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Menghitung pengunjung yang datang dari tautan bertanda saluran. Yang disimpan hanya jumlah per hari:
 * tidak ada cookie, alamat IP, atau nomor pengenal. Perambannya sendiri yang mengingat sudah pernah dihitung.
 */
final class Traffic
{
    public const string VISIT = 'kunjungan';
    public const string VISITOR = 'orang';
    public const string CLICK = 'klik';

    private const array COLUMNS = [self::VISIT => 'visits', self::VISITOR => 'visitors', self::CLICK => 'clicks'];
    /** Longgar, karena banyak pengunjung seluler memakai satu alamat IP. */
    private const int MAX_PER_HOUR = 600;

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, '/jejak', [
                'methods' => 'POST',
                'callback' => self::record(...),
                'permission_callback' => '__return_true',
                'args' => [
                    'dari' => ['type' => 'string', 'required' => true, 'maxLength' => 10],
                    'jenis' => ['type' => 'string', 'required' => true, 'enum' => array_keys(self::COLUMNS)],
                ],
            ]);
        });
        add_action('wp_enqueue_scripts', static function (): void {
            wp_enqueue_script_module('rl-jejak', plugins_url('assets/jejak.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/jejak.js'));
        });
        add_filter('script_module_data_rl-jejak', static fn (array $data): array => $data
            + ['alamat' => rest_url(CatalogApi::NAMESPACE . '/jejak'), 'kabar' => rest_url(CatalogApi::NAMESPACE . '/kabar')]);
    }

    public static function count(SocialChannel $channel, string $kind): void
    {
        global $wpdb;

        $column = self::COLUMNS[$kind];

        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (channel, day, %i) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE %i = %i + 1',
            Table::Traffic->name(),
            $column,
            $channel->value,
            current_datetime()->format('Y-m-d'),
            $column,
            $column,
        ));
    }

    /** @return array<string, object{visits: int, visitors: int, clicks: int}> Kuncinya nilai SocialChannel. */
    public static function results(int $days): array
    {
        global $wpdb;

        $start = $days === 0 ? '2000-01-01' : current_datetime()->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT channel, SUM(visits) visits, SUM(visitors) visitors, SUM(clicks) clicks FROM %i WHERE day >= %s GROUP BY channel',
            Table::Traffic->name(),
            $start,
        ), OBJECT_K);
        $results = [];

        foreach (SocialChannel::cases() as $channel) {
            $row = $rows[$channel->value] ?? null;
            $results[$channel->value] = (object) ['visits' => (int) ($row->visits ?? 0), 'visitors' => (int) ($row->visitors ?? 0), 'clicks' => (int) ($row->clicks ?? 0)];
        }

        return $results;
    }

    /** Jawabannya selalu sama, dikenal atau tidak salurannya. */
    private static function record(WP_REST_Request $request): WP_REST_Response
    {
        $channel = SocialChannel::tryFrom((string) $request['dari']);

        if ($channel !== null && RateLimiter::hit('jejak:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) <= self::MAX_PER_HOUR) {
            self::count($channel, (string) $request['jenis']);
        }

        return new WP_REST_Response(null, 204);
    }
}
