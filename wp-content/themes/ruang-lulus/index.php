<?php

/** Daftar artikel, arsip, dan hasil pencarian bawaan WordPress. */

declare(strict_types=1);

$title = match (true) {
    is_search() => 'Hasil pencarian: ' . get_search_query(false),
    is_archive() => wp_strip_all_tags(get_the_archive_title()),
    default => 'Artikel',
};

get_header();
rl_theme_page_header($title);
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php if (have_posts()) : ?>
            <?php get_template_part('template-parts/daftar-artikel'); ?>
        <?php else : ?>
            <p class="rl-lead">Belum ada artikel di sini.</p>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
