<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Catalog\CategoryTaxonomy;

/** E-book sebagai jenis konten, dengan alamat /e-book/judul/. Isinya diatur lewat RUANG LULUS > E-book, bukan editor WordPress. */
final class EbookType
{
    public const string NAME = 'rl_ebook';

    public static function register(): void
    {
        add_action('init', self::registerType(...));
    }

    public static function registerType(): void
    {
        register_post_type(self::NAME, [
            'labels' => ['name' => 'E-book', 'singular_name' => 'E-book'],
            'public' => true,
            'show_ui' => false,
            'show_in_nav_menus' => true,
            'has_archive' => 'e-book',
            'rewrite' => ['slug' => 'e-book', 'with_front' => false],
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
            'taxonomies' => [CategoryTaxonomy::NAME],
        ]);
    }

    public static function url(): string
    {
        return get_post_type_archive_link(self::NAME) ?: home_url('/e-book/');
    }
}
