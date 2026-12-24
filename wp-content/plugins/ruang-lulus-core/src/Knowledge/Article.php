<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Front\Pages;

/** Satu materi ujian. Alamatnya /pojok-ilmu/judul-materi/, nama lama bagian ini, supaya tautan yang sudah dibagikan tetap jalan. */
final class Article
{
    public const string NAME = 'rl_ilmu';
    /** Rubrik sudah tidak dipakai. Datanya tetap terdaftar supaya draf lama masih punya keterangan asalnya. */
    public const string RUBRIC = 'rl_rubrik';

    public static function register(): void
    {
        add_action('init', self::registerTypes(...));
        add_filter('enter_title_here', static fn (string $text, \WP_Post $post): string
            => $post->post_type === self::NAME ? 'Judul materi' : $text, 10, 2);
        add_action('template_redirect', self::redirectListing(...), 0);
    }

    /** Halaman depannya adalah halaman Materi. Tautan lama /pojok-ilmu/ dan rubriknya diarahkan ke sana. */
    private static function redirectListing(): void
    {
        $path = (string) wp_parse_url((string) wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        if (is_feed() || ! (is_post_type_archive(self::NAME) || (is_404() && str_contains($path, '/pojok-ilmu/rubrik/')))) {
            return;
        }

        wp_safe_redirect(self::url(), 301);
        exit;
    }

    public static function registerTypes(): void
    {
        register_taxonomy(self::RUBRIC, [self::NAME], ['public' => false, 'rewrite' => false]);

        register_post_type(self::NAME, [
            'labels' => [
                'name' => 'Materi',
                'singular_name' => 'Materi',
                'all_items' => 'Semua materi',
                'add_new' => 'Tulis materi',
                'add_new_item' => 'Tulis materi',
                'new_item' => 'Materi baru',
                'edit_item' => 'Edit materi',
                'view_item' => 'Lihat materi',
                'search_items' => 'Cari materi',
                'not_found' => 'Belum ada materi.',
                'not_found_in_trash' => 'Tidak ada materi di tempat sampah.',
                'featured_image' => 'Gambar utama',
                'set_featured_image' => 'Pilih gambar utama',
                'remove_featured_image' => 'Hapus gambar utama',
            ],
            'public' => true,
            'show_in_rest' => true,
            'has_archive' => 'pojok-ilmu',
            'rewrite' => ['slug' => 'pojok-ilmu', 'with_front' => false],
            'menu_icon' => 'dashicons-book-alt',
            'menu_position' => 4,
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'author', 'page-attributes'],
            // Kerangka untuk materi baru. Bagian yang dibiarkan kosong tidak tampil di situs.
            'template' => [
                ['core/paragraph', ['placeholder' => 'Pembuka: tulis apa yang akan dipelajari dan kenapa penting, dalam dua kalimat.']],
                ['core/heading', ['placeholder' => 'Judul bagian']],
                ['core/paragraph', ['placeholder' => 'Penjelasannya.']],
                ['core/heading', ['placeholder' => 'Sumber']],
                ['core/paragraph', ['placeholder' => 'Nama buku, peraturan, atau tautan yang kamu pakai.']],
            ],
        ]);
    }

    public static function url(): string
    {
        return Pages::url('materi');
    }
}
