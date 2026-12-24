<?php

declare(strict_types=1);

$menu = rl_theme_header_menu();
// Halaman umum tetap ada di menu HP dan di kaki situs.
$general = has_nav_menu('utama') ? [] : array_filter(rl_theme_menu(), static fn (array $item): bool => ! in_array($item[0], ['Simulasi', 'Pojok Ilmu'], true));
$account = is_user_logged_in() ? ['Dasbor', rl_url('dasbor')] : ['Masuk', rl_url('masuk')];
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#17195C">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="rl">
<a class="rl-lompat" href="#isi">Langsung ke isi</a>
<header class="rl-hero">
    <div class="rl-w">
        <nav class="rl-nav" aria-label="Navigasi utama">
            <a class="rl-logo" href="<?php echo esc_url(home_url('/')); ?>" aria-label="Ruang Lulus, beranda">
                <?php rl_theme_svg('logo/logo-horizontal-gelap'); ?>
            </a>
            <ul>
                <?php foreach ($menu as $item) : ?>
                    <li><?php rl_theme_menu_item($item, 'rl-menu-atas'); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if (is_user_logged_in()) : ?>
                <a class="rl-btn t" href="<?php echo esc_url($account[1]); ?>"><?php echo esc_html($account[0]); ?></a>
            <?php else : ?>
                <a class="masuk" href="<?php echo esc_url($account[1]); ?>"><?php echo esc_html($account[0]); ?></a>
                <a class="rl-btn t" href="<?php echo esc_url(rl_url('daftar')); ?>">Daftar<span class="rl-lebar">&nbsp;gratis</span></a>
            <?php endif; ?>
            <details class="rl-menu">
                <summary aria-label="Buka menu">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h10"/></svg>
                </summary>
                <div>
                    <?php foreach ($menu as $item) : ?>
                        <?php rl_theme_menu_item($item, 'rl-menu-hp'); ?>
                    <?php endforeach; ?>
                    <hr>
                    <?php foreach ([...$general, $account] as [$title, $url]) : ?>
                        <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($title); ?></a>
                    <?php endforeach; ?>
                </div>
            </details>
        </nav>
        <?php
        if (is_front_page()) {
            get_template_part('template-parts/beranda/hero');
        } elseif (is_page('tentang')) {
            get_template_part('template-parts/hero-tentang');
        }
        ?>
    </div>
</header>
<main id="isi">
