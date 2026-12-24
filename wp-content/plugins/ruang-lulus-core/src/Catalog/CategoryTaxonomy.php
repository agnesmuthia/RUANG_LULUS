<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Knowledge\Article;

/** Kategori ujian bertingkat: Ruang > Ujian > Subtes > Materi. URL-nya /ruang/asn/cpns/tiu/. */
final class CategoryTaxonomy
{
    public const string NAME = 'rl_kategori';

    public const string META_STATUS = 'rl_status';
    public const string META_ORDER = 'rl_order';
    public const string META_ICON = 'rl_icon';
    public const string META_SEO_TITLE = 'rl_seo_title';
    public const string META_SEO_DESCRIPTION = 'rl_seo_description';
    public const string META_KEY = 'rl_seed_key';

    public static function register(): void
    {
        add_action('init', self::registerTaxonomy(...));
    }

    public static function registerTaxonomy(): void
    {
        $manage = Capability::ManageCategories->value;

        register_taxonomy(self::NAME, ['post', Article::NAME], [
            'labels' => [
                'name' => 'Kategori Ujian',
                'singular_name' => 'Kategori Ujian',
                'search_items' => 'Cari kategori',
                'all_items' => 'Semua kategori',
                'parent_item' => 'Induk',
                'parent_item_colon' => 'Induk:',
                'edit_item' => 'Edit kategori',
                'update_item' => 'Simpan kategori',
                'add_new_item' => 'Tambah kategori',
                'new_item_name' => 'Nama kategori baru',
                'not_found' => 'Kategori belum ada.',
            ],
            'hierarchical' => true,
            'public' => true,
            'show_in_rest' => true,
            'show_in_menu' => false,
            'show_admin_column' => true,
            'rewrite' => ['slug' => 'ruang', 'hierarchical' => true, 'with_front' => false],
            'capabilities' => [
                'manage_terms' => $manage,
                'edit_terms' => $manage,
                'delete_terms' => $manage,
                'assign_terms' => 'edit_posts',
            ],
        ]);

        register_term_meta(self::NAME, self::META_STATUS, [
            'type' => 'string',
            'single' => true,
            'sanitize_callback' => static fn (mixed $value): string
                => (CategoryStatus::tryFrom((string) $value) ?? CategoryStatus::Preparing)->value,
        ]);
        register_term_meta(self::NAME, self::META_ORDER, [
            'type' => 'integer',
            'single' => true,
            'sanitize_callback' => 'absint',
        ]);
        register_term_meta(self::NAME, self::META_ICON, [
            'type' => 'string',
            'single' => true,
            'sanitize_callback' => 'sanitize_key',
        ]);
    }
}
