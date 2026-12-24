<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

/** Tulisan Pojok Ilmu: sejarah, fakta unik, dan materi pelajaran. Alamatnya /pojok-ilmu/judul-tulisan/. */
final class Article
{
    public const string NAME = 'rl_ilmu';
    public const string RUBRIC = 'rl_rubrik';

    /** Rubrik awal. Setelah dibuat, nama dan urutannya diatur admin. */
    public const array RUBRICS = [
        'sejarah' => ['Sejarah', 'Peristiwa, tokoh, dan latar belakang yang membentuk Indonesia dan dunia.'],
        'fakta-unik' => ['Fakta Unik', 'Pengetahuan singkat yang jarang dibahas, lengkap dengan sumbernya.'],
        'materi-pelajaran' => ['Materi Pelajaran', 'Penjelasan konsep dan cara mengerjakan, untuk dibaca sebelum atau sesudah latihan.'],
    ];

    public static function register(): void
    {
        add_action('init', self::registerTypes(...));
        add_filter('enter_title_here', static fn (string $text, \WP_Post $post): string
            => $post->post_type === self::NAME ? 'Judul tulisan' : $text, 10, 2);
        // Halaman yang belum punya tulisan tidak diindeks Google.
        add_filter('wp_robots', static fn (array $robots): array
            => self::isListing() && ! have_posts() ? ['noindex' => true, 'follow' => true] : $robots);
    }

    public static function registerTypes(): void
    {
        // Rubrik didaftarkan lebih dulu supaya /pojok-ilmu/rubrik/ tidak dibaca sebagai judul tulisan.
        register_taxonomy(self::RUBRIC, [self::NAME], [
            'labels' => [
                'name' => 'Rubrik',
                'singular_name' => 'Rubrik',
                'all_items' => 'Semua rubrik',
                'edit_item' => 'Edit rubrik',
                'update_item' => 'Simpan rubrik',
                'add_new_item' => 'Tambah rubrik',
                'new_item_name' => 'Nama rubrik baru',
                'search_items' => 'Cari rubrik',
                'not_found' => 'Rubrik belum ada.',
            ],
            'hierarchical' => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'rewrite' => ['slug' => 'pojok-ilmu/rubrik', 'with_front' => false],
        ]);

        register_post_type(self::NAME, [
            'labels' => [
                'name' => 'Pojok Ilmu',
                'singular_name' => 'Tulisan',
                'all_items' => 'Semua tulisan',
                'add_new' => 'Tulis baru',
                'add_new_item' => 'Tulis baru',
                'new_item' => 'Tulisan baru',
                'edit_item' => 'Edit tulisan',
                'view_item' => 'Lihat tulisan',
                'search_items' => 'Cari tulisan',
                'not_found' => 'Belum ada tulisan.',
                'not_found_in_trash' => 'Tidak ada tulisan di tempat sampah.',
                'featured_image' => 'Gambar utama',
                'set_featured_image' => 'Pilih gambar utama',
                'remove_featured_image' => 'Hapus gambar utama',
            ],
            'public' => true,
            'show_in_rest' => true,
            'has_archive' => 'pojok-ilmu',
            'rewrite' => ['slug' => 'pojok-ilmu', 'with_front' => false],
            'menu_icon' => 'dashicons-lightbulb',
            'menu_position' => 4,
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'author'],
            // Kerangka untuk tulisan baru. Bagian yang dibiarkan kosong tidak tampil di situs.
            'template' => [
                ['core/paragraph', ['placeholder' => 'Pembuka: tulis fakta atau pertanyaan yang paling menarik dalam dua kalimat.']],
                ['core/heading', ['placeholder' => 'Judul bagian']],
                ['core/paragraph', ['placeholder' => 'Penjelasannya.']],
                ['core/heading', ['placeholder' => 'Sumber']],
                ['core/paragraph', ['placeholder' => 'Nama buku, peraturan, atau tautan yang kamu pakai.']],
            ],
        ]);
    }

    /** Halaman depan Pojok Ilmu atau salah satu rubriknya. */
    public static function isListing(): bool
    {
        return is_post_type_archive(self::NAME) || is_tax(self::RUBRIC);
    }

    public static function url(): string
    {
        return (string) get_post_type_archive_link(self::NAME);
    }
}
