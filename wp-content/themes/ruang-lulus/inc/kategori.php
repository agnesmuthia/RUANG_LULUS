<?php

/** Tampilan kategori ujian. */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Store\EbookKind;
use RuangLulus\Core\Store\Shelf;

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
    'osn' => ['#6B4EF0', '#4A2FCB'],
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

/**
 * Menu ujian di kepala situs. Menu dari Tampilan > Menu didahulukan bila admin sudah membuatnya.
 *
 * @return list<array{title: string, url: string, soon: bool, active: bool, children: list<array{title: string, url: string, soon: bool, active: bool}>}>
 */
function rl_theme_header_menu(): array
{
    if (has_nav_menu('utama')) {
        return array_map(
            static fn (array $item): array => ['title' => $item[0], 'url' => $item[1], 'soon' => false, 'active' => false, 'children' => []],
            rl_theme_menu(),
        );
    }

    $current = rl_current_category();
    $path = $current === null ? [] : [$current->id, ...array_column(rl_category_ancestors($current), 'id')];
    $link = static fn (Category $category, ?string $title = null): array => [
        'title' => $title ?? $category->name,
        'url' => $category->url,
        'soon' => $category->status === CategoryStatus::Preparing,
        'active' => in_array($category->id, $path, true),
        'children' => [],
    ];
    $soldiers = rl_category('polri-tni');
    $entries = [
        'CPNS' => [rl_category('asn/cpns')],
        'PPPK' => [rl_category('asn/pppk')],
        'TNI/Polri' => $soldiers === null ? [] : rl_category_children($soldiers->id),
        'LPDP' => [rl_category('scholarship/lpdp')],
        'IELTS' => array_map(rl_category(...), ['bahasa/ielts-academic', 'bahasa/ielts-general-training']),
        'TKA' => array_map(rl_category(...), ['sekolah/tka-sd', 'sekolah/tka-smp', 'sekolah/tka-sma', 'sekolah/tka-smk']),
        'UTBK' => [rl_category('kampus/utbk-snbt')],
    ];
    $menu = [];
    $page = static fn (string $title, string $url, bool $active): array
        => ['title' => $title, 'url' => $url, 'soon' => false, 'active' => $active, 'children' => []];

    foreach ($entries as $title => $categories) {
        // Kategori yang disembunyikan admin bernilai null, jadi tidak ikut tampil.
        $links = array_map($link, array_values(array_filter($categories)));

        if (count($links) === 1) {
            $menu[] = ['title' => $title] + $links[0];
        } elseif ($links !== []) {
            $menu[] = [
                'title' => $title,
                'url' => '',
                'soon' => array_all($links, static fn (array $child): bool => $child['soon']),
                'active' => array_any($links, static fn (array $child): bool => $child['active']),
                'children' => $links,
            ];
        }
    }

    $civil = rl_civil_menu();

    if ($civil !== []) {
        // CPNS punya dua tahap tes, masing-masing dengan paket soalnya sendiri, lalu materi keduanya.
        $stages = array_map(static fn (array $stage): array => [
            'title' => $stage['title'],
            'url' => $stage['url'],
            'soon' => false,
            'active' => in_array($stage['category']?->id, $path, true),
            'children' => [],
            'note' => $stage['note'],
        ], $civil);
        $stages[0]['active'] = $stages[0]['active'] && ! $stages[1]['active'];
        $menu[0] = ['title' => 'CPNS', 'url' => '', 'soon' => false, 'active' => array_any($stages, static fn (array $stage): bool => $stage['active']), 'children' => $stages];
    }

    $olympiad = array_map($link, rl_olympiad_levels());

    if ($olympiad !== []) {
        $menu[] = [
            'title' => 'OSN',
            'url' => '',
            'soon' => array_all($olympiad, static fn (array $child): bool => $child['soon']),
            'active' => array_any($olympiad, static fn (array $child): bool => $child['active']),
            'children' => [...$olympiad, $page('Materi OSN', add_query_arg('ujian', rl_olympiad_levels()[0]->slug, rl_url('materi')), false)],
        ];
    }

    $isStore = is_post_type_archive('rl_ebook') || is_singular('rl_ebook');
    $shelves = [$page('Semua e-book', rl_ebooks_url(), false)];

    foreach (Shelf::all() as $key => $name) {
        $shelves[] = $page($name, add_query_arg('rak', $key, rl_ebooks_url()), false);
    }

    foreach ([EbookKind::Lesson, EbookKind::Article] as $kind) {
        $shelves[] = $page($kind->label(), add_query_arg('jenis', $kind->value, rl_ebooks_url()), false);
    }

    return [
        $page('Beranda', home_url('/'), is_front_page()),
        $page('Materi', rl_knowledge_url(), rl_is_knowledge()),
        ...$menu,
        ['title' => 'E-book', 'url' => '', 'soon' => false, 'active' => $isStore, 'children' => $shelves],
        $page('Simulasi', rl_url('simulasi'), rl_is_page('simulasi')),
    ];
}

/** @param array{title: string, url: string, soon: bool, active: bool, note?: string} $item */
function rl_theme_menu_link(array $item): void
{
    printf(
        '<a href="%s"%s>%s%s</a>',
        esc_url($item['url']),
        $item['active'] ? ' aria-current="true"' : '',
        esc_html($item['title']),
        match (true) {
            ($item['note'] ?? '') !== '' => ' <small>' . esc_html($item['note']) . '</small>',
            $item['soon'] => ' <small>Disiapkan</small>',
            default => '',
        },
    );
}

/** Ujian dengan beberapa jenjang dibuka sebagai daftar, sisanya langsung menjadi tautan. */
function rl_theme_menu_item(array $item, string $group): void
{
    if ($item['children'] === []) {
        rl_theme_menu_link($item);

        return;
    }

    printf(
        '<details class="rl-turun" name="%s"><summary%s>%s%s</summary><div>',
        esc_attr($group),
        $item['active'] ? ' aria-current="true"' : '',
        esc_html($item['title']),
        $item['soon'] ? ' <small>Disiapkan</small>' : '',
    );
    array_walk($item['children'], static fn (array $child) => rl_theme_menu_link($child));
    echo '</div></details>';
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
