<?php

/** Beranda. Setiap bagian berada di template-parts/beranda/ dan urutannya bisa diubah di sini. */

declare(strict_types=1);

get_header();

foreach (['ruang', 'simulasi', 'latihan', 'paket', 'cara', 'dasbor', 'ebook', 'ajakan'] as $section) {
    get_template_part("template-parts/beranda/{$section}");
}

get_footer();
