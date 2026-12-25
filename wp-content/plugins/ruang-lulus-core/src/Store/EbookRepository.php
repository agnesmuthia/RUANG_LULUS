<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use WP_Post;

final class EbookRepository
{
    public static function find(int $id): ?Ebook
    {
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof WP_Post && $post->post_type === EbookType::NAME ? Ebook::fromPost($post) : null;
    }

    public static function findPublished(string $slug): ?Ebook
    {
        $post = $slug === '' ? null : get_page_by_path($slug, OBJECT, EbookType::NAME);

        return $post instanceof WP_Post && $post->post_status === 'publish' ? Ebook::fromPost($post) : null;
    }

    /**
     * @param array<string, mixed> $query
     * @return list<Ebook>
     */
    public static function published(int $limit = -1, array $query = []): array
    {
        return self::query(['post_status' => 'publish', 'numberposts' => $limit, ...$query]);
    }

    /** @return list<Ebook> Termasuk draf, untuk wp-admin. */
    public static function all(): array
    {
        return self::query(['post_status' => ['publish', 'draft'], 'numberposts' => -1]);
    }

    /** @return list<Ebook> Yang ujiannya sama lebih dulu, lalu e-book lain. */
    public static function related(Ebook $ebook, int $limit = 4): array
    {
        $category = $ebook->category();
        $same = $category === null ? [] : self::published($limit, [
            'post__not_in' => [$ebook->id],
            'tax_query' => [['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $category->id]],
        ]);
        $rest = $limit - count($same);

        return [...$same, ...($rest > 0 ? self::published($rest, ['post__not_in' => [$ebook->id, ...array_column($same, 'id')]]) : [])];
    }

    /**
     * @param array<string, mixed> $query
     * @return list<Ebook>
     */
    private static function query(array $query): array
    {
        return array_map(Ebook::fromPost(...), get_posts(['post_type' => EbookType::NAME, 'orderby' => 'date', 'suppress_filters' => false, ...$query]));
    }
}
