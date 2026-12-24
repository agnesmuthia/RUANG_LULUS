<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use WP_REST_Request;
use WP_REST_Response;

/** GET /wp-json/ruang-lulus/v1/kategori?q=cpns dipakai saran pencarian. Isinya data publik. */
final class CatalogApi
{
    public const string NAMESPACE = 'ruang-lulus/v1';

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(self::NAMESPACE, '/kategori', [
                'methods' => 'GET',
                'callback' => self::search(...),
                'permission_callback' => '__return_true',
                'args' => [
                    'q' => [
                        'type' => 'string',
                        'required' => true,
                        'maxLength' => 80,
                        'sanitize_callback' => 'sanitize_text_field',
                        'validate_callback' => 'rest_validate_request_arg',
                    ],
                ],
            ]);
        });
    }

    private static function search(WP_REST_Request $request): WP_REST_Response
    {
        $results = array_map(
            static fn (Category $category): array => [
                'name' => $category->name,
                'path' => implode(' / ', array_map(
                    static fn (Category $ancestor): string => $ancestor->name,
                    Catalog::ancestorsOf($category),
                )),
                'url' => $category->url,
                'status' => $category->status->label(),
            ],
            Catalog::search((string) $request['q'], 6),
        );

        $response = new WP_REST_Response($results);
        $response->header('Cache-Control', 'public, max-age=300');

        return $response;
    }
}
