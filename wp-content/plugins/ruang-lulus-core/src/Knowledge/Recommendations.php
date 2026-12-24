<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use WP_Post;

/** Memilih tulisan Pojok Ilmu untuk halaman hasil berdasarkan kategori ujian yang dicentang penulisnya. */
final class Recommendations
{
    /**
     * @param array<int, float> $scores Nilai setiap kategori materi, 0 sampai 1.
     * @param int $examTermId Kategori simulasi atau latihannya.
     * @return list<WP_Post> Tulisan untuk materi terlemah lebih dulu.
     */
    public static function for(array $scores, int $examTermId, int $limit = 3): array
    {
        asort($scores);
        $materials = array_keys($scores);
        // Materi terlemah, lalu subtesnya, lalu ujiannya. Tulisan yang lebih khusus selalu didahulukan.
        $order = array_flip(array_values(array_unique([
            ...$materials,
            ...array_merge(...array_map(self::ancestors(...), $materials)),
            $examTermId,
            ...self::ancestors($examTermId),
        ])));

        $posts = get_posts([
            'post_type' => Article::NAME,
            'numberposts' => 100,
            'tax_query' => [[
                'taxonomy' => CategoryTaxonomy::NAME,
                'terms' => array_keys($order),
                'include_children' => false,
            ]],
        ]);
        $rank = [];

        foreach ($posts as $post) {
            $terms = get_the_terms($post, CategoryTaxonomy::NAME) ?: [];
            $rank[$post->ID] = min(array_map(static fn (\WP_Term $term): int => $order[$term->term_id] ?? PHP_INT_MAX, $terms));
        }

        // usort mempertahankan urutan awal, jadi pada peringkat yang sama tulisan terbaru tampil lebih dulu.
        usort($posts, static fn (WP_Post $a, WP_Post $b): int => $rank[$a->ID] <=> $rank[$b->ID]);

        return array_slice($posts, 0, $limit);
    }

    /** @return list<int> Dari induk terdekat sampai ruangnya. */
    private static function ancestors(int $termId): array
    {
        $category = Catalog::find($termId);

        return $category === null ? [] : array_reverse(array_column(Catalog::ancestorsOf($category), 'id'));
    }
}
