<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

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

    /** @return list<Ebook> Yang ujian, jenis, dan kata di judulnya paling mirip lebih dulu, lalu yang terbaru. */
    public static function related(Ebook $ebook, int $limit = 4): array
    {
        $words = static fn (string $title): array => array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), flags: PREG_SPLIT_NO_EMPTY) ?: [],
            static fn (string $word): bool => mb_strlen($word) > 2 && ! in_array($word, ['dan', 'yang', 'untuk', 'cara', 'dengan'], true),
        );
        $mine = $words($ebook->title);
        $category = $ebook->category()?->id;
        $score = static fn (Ebook $other): int => ($category !== null && $other->category()?->id === $category ? 5 : 0)
            + ($other->kind === $ebook->kind ? 2 : 0)
            + count(array_intersect($mine, $words($other->title)));
        $others = self::published(200, ['post__not_in' => [$ebook->id]]);
        usort($others, static fn (Ebook $a, Ebook $b): int => $score($b) <=> $score($a));

        return array_slice($others, 0, $limit);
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
