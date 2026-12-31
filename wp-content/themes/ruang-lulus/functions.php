<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

require __DIR__ . '/inc/tampilan.php';
require __DIR__ . '/inc/kategori.php';
require __DIR__ . '/inc/ebook.php';

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('editor-styles');
    add_editor_style(['assets/css/tokens.css', 'assets/css/editor.css']);
    register_nav_menus(['utama' => 'Menu utama']);
});

add_action('wp_enqueue_scripts', static function (): void {
    rl_theme_style('tokens');
    rl_theme_style('beranda', ['rl-tokens']);
    rl_theme_style('menu', ['rl-beranda']);
    rl_theme_style('situs', ['rl-menu']);
    rl_theme_style('latihan', ['rl-situs']);
    rl_theme_style('ujian', ['rl-situs']);
    rl_theme_style('ilmu', ['rl-situs']);
    rl_theme_style('langganan', ['rl-ilmu']);
    rl_theme_style('ebook', ['rl-langganan']);
    rl_theme_style('panduan', ['rl-ujian', 'rl-ilmu']);
    rl_theme_style('belajar', ['rl-ujian', 'rl-ilmu']);

    wp_enqueue_script_module('rl-situs', get_theme_file_uri('assets/js/situs.js'), [], rl_theme_version('assets/js/situs.js'));
});

// Alamat API untuk saran pencarian, dibaca assets/js/situs.js.
add_filter('script_module_data_rl-situs', static fn (array $data): array => $data + [
    'cari' => rest_url('ruang-lulus/v1/kategori'),
]);

add_action('login_enqueue_scripts', static function (): void {
    rl_theme_style('tokens');
    rl_theme_style('login', ['rl-tokens']);
});
// wp-login.php juga menawarkan pendaftaran, karena siswa bisa sampai ke sana dari tautan lama.
add_action('login_form', static function (): void {
    if (rl_theme_has_core()) {
        printf('<p class="rl-daftar">Belum punya akun? <a href="%s">Daftar jadi member</a></p>', esc_url(rl_url('daftar')));
    }
});
// Sesudah keluar, kembali ke halaman masuk milik situs, bukan wp-login.php.
add_filter('logout_redirect', static fn (string $to, string $requested): string
    => $requested === '' && rl_theme_has_core() ? rl_url('masuk') : $to, 10, 2);
add_filter('login_headerurl', static fn (): string => home_url('/'));
add_filter('login_headertext', static fn (): string => 'RUANG LULUS');

add_action('wp_head', 'rl_theme_favicon');
add_action('login_head', 'rl_theme_favicon');

add_action('admin_notices', static function (): void {
    if (! rl_theme_has_core() && current_user_can('activate_plugins')) {
        echo '<div class="notice notice-error"><p>Tema RUANG LULUS membutuhkan plugin <strong>RUANG LULUS Core</strong>. Aktifkan lewat menu Plugins.</p></div>';
    }
});

// Tanpa plugin inti, situs menampilkan pemberitahuan, bukan halaman error.
add_action('template_redirect', static function (): void {
    if (! rl_theme_has_core()) {
        wp_die('Situs sedang disiapkan. Silakan kembali lagi nanti.', 'RUANG LULUS', ['response' => 503]);
    }
}, 0);
