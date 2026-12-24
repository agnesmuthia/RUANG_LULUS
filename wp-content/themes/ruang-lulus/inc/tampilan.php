<?php

/** Fungsi bantu tampilan. */

declare(strict_types=1);

defined('ABSPATH') || exit;

function rl_theme_has_core(): bool
{
    return function_exists('rl_url');
}

/** Nomor versi dari waktu perubahan file, supaya browser langsung memuat versi terbaru. */
function rl_theme_version(string $file): string
{
    return (string) filemtime(get_theme_file_path($file));
}

/** @param list<string> $deps */
function rl_theme_style(string $name, array $deps = []): void
{
    $file = "assets/css/{$name}.css";
    wp_enqueue_style("rl-{$name}", get_theme_file_uri($file), $deps, rl_theme_version($file));
}

/** Mencetak file SVG milik tema langsung ke halaman agar bisa dianimasikan lewat CSS. */
function rl_theme_svg(string $path): void
{
    $file = get_theme_file_path("assets/{$path}.svg");

    if (is_file($file)) {
        readfile($file);
    }
}

function rl_theme_favicon(): void
{
    // Ikon dari Tampilan > Penyesuai didahulukan bila admin sudah mengunggahnya.
    if (has_site_icon()) {
        return;
    }

    printf(
        '<link rel="icon" href="%1$s/favicon.svg" type="image/svg+xml"><link rel="icon" href="%1$s/favicon-32.png" sizes="32x32"><link rel="apple-touch-icon" href="%1$s/favicon-180.png">' . "\n",
        esc_url(get_theme_file_uri('assets/logo')),
    );
}

/** @return list<array{string, string}> Judul dan alamat. Diatur lewat Tampilan > Menu, atau memakai daftar bawaan. */
function rl_theme_menu(): array
{
    $menuId = get_nav_menu_locations()['utama'] ?? 0;
    $items = $menuId ? wp_get_nav_menu_items($menuId) : [];

    if ($items) {
        return array_map(static fn (object $item): array => [$item->title, $item->url], $items);
    }

    return [
        ['Ruang ujian', rl_url('ruang')],
        ['Simulasi', home_url('/#simulasi')],
        ['Cara belajar', home_url('/#cara')],
        ['E-book', home_url('/#ebook')],
    ];
}

/** Kepala halaman bagian dalam: judul besar di atas latar ungu muda. */
function rl_theme_page_header(string $title, string $lead = ''): void
{
    ?>
    <div class="rl-kepala">
        <div class="rl-w">
            <h1><?php echo esc_html($title); ?></h1>
            <?php if ($lead !== '') : ?>
                <p class="rl-lead"><?php echo esc_html($lead); ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
