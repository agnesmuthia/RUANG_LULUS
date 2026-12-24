<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use WP_Query;
use WP_Term;

/** Halaman kategori tanpa isi tidak diindeks Google. Judul dan deskripsinya diatur Front\Seo. */
final class CategorySeo
{
    public static function register(): void
    {
        add_action('pre_get_posts', self::hideHiddenCategory(...));
        // Halaman ujian berisi paket soal. Materinya punya halaman sendiri, jadi tidak ikut terdaftar sebagai artikel.
        add_action('pre_get_posts', static function (\WP_Query $query): void {
            if (! is_admin() && $query->is_main_query() && $query->is_tax(CategoryTaxonomy::NAME)) {
                $query->set('post_type', 'post');
            }
        });
        add_filter('wp_robots', self::robots(...));
        add_filter('rank_math/frontend/robots', self::rankMathRobots(...));
        add_filter('wp_sitemaps_taxonomies_query_args', self::sitemapArgs(...), 10, 2);
        add_filter('wp_sitemaps_add_provider', static fn (mixed $provider, string $name): mixed
            => $name === 'users' ? false : $provider, 10, 2);
    }

    public static function current(): ?Category
    {
        $term = is_tax(CategoryTaxonomy::NAME) ? get_queried_object() : null;

        return $term instanceof WP_Term ? Catalog::find($term->term_id) : null;
    }

    private static function hideHiddenCategory(WP_Query $query): void
    {
        if (! is_admin() && $query->is_main_query() && $query->is_tax(CategoryTaxonomy::NAME) && self::current() === null) {
            $query->set_404();
            status_header(404);
            nocache_headers();
        }
    }

    private static function shouldIndex(): bool
    {
        return ! is_tax(CategoryTaxonomy::NAME) || self::current()?->status === CategoryStatus::Open;
    }

    /**
     * @param array<string, mixed> $robots
     * @return array<string, mixed>
     */
    private static function robots(array $robots): array
    {
        return self::shouldIndex() ? $robots : ['noindex' => true, 'follow' => true];
    }

    /**
     * @param array<string, string> $robots
     * @return array<string, string>
     */
    private static function rankMathRobots(array $robots): array
    {
        return self::shouldIndex() ? $robots : ['index' => 'noindex', 'follow' => 'follow'];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function sitemapArgs(array $args, string $taxonomy): array
    {
        if ($taxonomy === CategoryTaxonomy::NAME) {
            $args['hide_empty'] = false;
            $args['meta_query'] = [
                ['key' => CategoryTaxonomy::META_STATUS, 'value' => CategoryStatus::Open->value],
            ];
        }

        return $args;
    }
}
