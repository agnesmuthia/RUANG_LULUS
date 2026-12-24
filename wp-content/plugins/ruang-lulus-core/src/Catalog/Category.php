<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use WP_Term;

/** Data satu kategori yang siap dipakai tema. */
final readonly class Category
{
    public function __construct(
        public int $id,
        public int $parentId,
        public string $slug,
        public string $name,
        public string $description,
        public CategoryStatus $status,
        public int $order,
        public string $icon,
        public string $url,
    ) {
    }

    public static function fromTerm(WP_Term $term): self
    {
        $status = (string) get_term_meta($term->term_id, CategoryTaxonomy::META_STATUS, true);

        return new self(
            id: $term->term_id,
            parentId: $term->parent,
            slug: $term->slug,
            // Nama term disimpan WordPress dalam bentuk ter-escape ("&amp;"), jadi dikembalikan ke teks biasa.
            name: wp_specialchars_decode($term->name),
            description: wp_specialchars_decode($term->description),
            status: CategoryStatus::tryFrom($status) ?? CategoryStatus::Preparing,
            order: (int) get_term_meta($term->term_id, CategoryTaxonomy::META_ORDER, true),
            icon: (string) get_term_meta($term->term_id, CategoryTaxonomy::META_ICON, true),
            url: (string) get_term_link($term),
        );
    }
}
