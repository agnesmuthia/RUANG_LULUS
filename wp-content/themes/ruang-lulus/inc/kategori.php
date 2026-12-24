<?php

/** Tampilan kategori ujian. */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;

defined('ABSPATH') || exit;

/** Warna pintu setiap ruang: [warna dasar, warna daun pintu]. */
const RL_THEME_DOORS = [
    'asn' => ['#6B4EF0', '#4A2FCB'],
    'scholarship' => ['#C9BEFF', '#A08CF8'],
    'sekolah' => ['#21D4C2', '#0FA193'],
    'kampus' => ['#C9BEFF', '#A08CF8'],
    'polri-tni' => ['#17195C', '#3B3E94'],
    'karier' => ['#21D4C2', '#0FA193'],
    'guru' => ['#6B4EF0', '#4A2FCB'],
    'bahasa' => ['#E3DEFF', '#BDB0FB'],
];

function rl_theme_door(Category $room): void
{
    [$base, $leaf] = RL_THEME_DOORS[$room->icon] ?? ['#6B4EF0', '#4A2FCB'];

    printf('<div class="rl-kusen" style="--b:%s;--d:%s">', esc_attr($base), esc_attr($leaf));
    rl_theme_svg('img/ruang/' . (isset(RL_THEME_DOORS[$room->icon]) ? $room->icon : 'asn'));
    echo '</div>';
}

function rl_theme_status(Category $category): void
{
    $highlight = in_array($category->status, [CategoryStatus::Open, CategoryStatus::Next], true);

    printf('<span class="rl-tag%s">%s</span>', $highlight ? ' on' : '', esc_html($category->status->label()));
}

/** Ringkasan isi, misalnya "TWK, TIU, TKP, dan 1 lainnya". */
function rl_theme_children_summary(Category $category, int $limit = 3): string
{
    $names = array_column(rl_category_children($category->id), 'name');
    $rest = count($names) - $limit;

    return implode(', ', array_slice($names, 0, $limit)) . ($rest > 0 ? ", dan {$rest} lainnya" : '');
}

/** @param 'h2'|'h3' $heading */
function rl_theme_room_grid(string $heading): void
{
    echo '<ul class="rl-pintu">';

    foreach (rl_rooms() as $room) {
        printf('<li><a href="%s">', esc_url($room->url));
        rl_theme_door($room);
        printf(
            '<%1$s class="rl-pintu-nama">%2$s</%1$s><p>%3$s</p>',
            tag_escape($heading),
            esc_html($room->name),
            esc_html(rl_theme_children_summary($room)),
        );
        rl_theme_status($room);
        echo '</a></li>';
    }

    echo '</ul>';
}
