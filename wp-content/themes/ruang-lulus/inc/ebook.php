<?php

/** Tampilan e-book. */

declare(strict_types=1);

use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Store\Ebook;

defined('ABSPATH') || exit;

/** Warna sampul per ruang: [latar, tulisan]. */
const RL_THEME_COVERS = [
    'asn' => ['#6B4EF0', '#fff'],
    'scholarship' => ['#17195C', '#fff'],
    'sekolah' => ['#21D4C2', '#17195C'],
    'kampus' => ['#C9BEFF', '#17195C'],
    'polri-tni' => ['#17195C', '#fff'],
    'karier' => ['#21D4C2', '#17195C'],
    'guru' => ['#6B4EF0', '#fff'],
    'bahasa' => ['#C9BEFF', '#17195C'],
    'osn' => ['#6B4EF0', '#fff'],
];

/** Sampul yang diunggah pengelola, atau sampul bawaan dengan judul dan gambar ruangnya. */
function rl_theme_ebook_cover(Ebook $ebook): void
{
    if (has_post_thumbnail($ebook->id)) {
        printf('<div class="rl-sampul is-foto">%s</div>', get_the_post_thumbnail($ebook->id, 'large', ['alt' => "Sampul {$ebook->title}"]));

        return;
    }

    $category = $ebook->category();
    $icon = $category === null ? 'asn' : (rl_category_ancestors($category)[0] ?? $category)->icon;
    [$background, $ink] = RL_THEME_COVERS[$icon] ?? RL_THEME_COVERS['asn'];

    // Judulnya sudah ditulis di samping sampul, jadi tidak dibacakan dua kali.
    printf('<div class="rl-sampul" aria-hidden="true" style="--b:%s;--k:%s"><strong>%s</strong>', esc_attr($background), esc_attr($ink), esc_html($ebook->title));
    rl_theme_svg('img/ruang/' . (isset(RL_THEME_COVERS[$icon]) ? $icon : 'asn'));
    echo '</div>';
}

function rl_theme_ebook_price(Ebook $ebook): void
{
    echo '<p class="rl-ebook-harga">';

    if ($ebook->salePrice !== null) {
        printf('<s><span class="rl-sr">Harga biasa </span>%s</s> ', esc_html(Plan::rupiah($ebook->price)));
    }

    printf('<strong>%s</strong></p>', esc_html($ebook->priceLabel()));
}

/** @param list<Ebook> $ebooks */
function rl_theme_ebook_grid(array $ebooks, string $heading = 'h3'): void
{
    echo '<ul class="rl-buku">';

    foreach ($ebooks as $ebook) {
        printf('<li><a href="%s">', esc_url($ebook->url));
        rl_theme_ebook_cover($ebook);
        printf('<%1$s>%2$s</%1$s>', tag_escape($heading), esc_html($ebook->title));
        printf('<p>%s</p>', esc_html(implode(', ', array_filter([$ebook->category()->name ?? 'Umum', $ebook->subject]))));
        rl_theme_ebook_price($ebook);
        echo '</a></li>';
    }

    echo '</ul>';
}
