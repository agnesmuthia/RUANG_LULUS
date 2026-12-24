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
        ['Simulasi', rl_url('simulasi')],
        ['Pojok Ilmu', rl_knowledge_url()],
        ['Minta contoh soal', rl_url('minta-soal')],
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

/** Gambar utama tulisan, atau ikon rubriknya bila penulis belum memilih gambar. */
function rl_theme_knowledge_image(?WP_Term $rubric): void
{
    if (has_post_thumbnail()) {
        the_post_thumbnail('medium_large', ['class' => 'rl-ilmu-gambar', 'alt' => '']);

        return;
    }

    $icons = [
        // Jam pasir.
        'sejarah' => '<path d="M7 3h10M7 21h10M8 3c0 5 8 6 8 9s-8 4-8 9M16 3c0 5-8 6-8 9s8 4 8 9"/>',
        // Lampu.
        'fakta-unik' => '<path d="M9 18h6M10 21h4M8.5 15A6.5 6.5 0 1 1 15.5 15c-.6.5-.5 1.5-.5 3H9c0-1.5.1-2.5-.5-3Z"/>',
        // Buku terbuka.
        'materi-pelajaran' => '<path d="M12 6c-2-1.5-5-2-9-2v14c4 0 7 .5 9 2 2-1.5 5-2 9-2V4c-4 0-7 .5-9 2Zm0 0v14"/>',
    ];
    $slug = isset($icons[$rubric?->slug]) ? $rubric->slug : 'materi-pelajaran';

    printf(
        '<span class="rl-ilmu-gambar is-%s" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">%s</svg></span>',
        esc_attr($slug),
        $icons[$slug],
    );
}
