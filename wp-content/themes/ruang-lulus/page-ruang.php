<?php

/** Halaman /ruang/: semua ruang dan hasil pencarian ujian. */

declare(strict_types=1);

$query = trim(sanitize_text_field(wp_unslash($_GET['cari'] ?? '')));
$results = $query !== '' ? rl_search_categories($query) : [];

get_header();
rl_theme_page_header(get_the_title(), get_the_excerpt());
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php get_template_part('template-parts/cari', args: ['query' => $query]); ?>
        <?php if ($query !== '') : ?>
            <div class="rl-temuan">
                <h2>Hasil untuk &ldquo;<?php echo esc_html($query); ?>&rdquo;</h2>
                <?php if ($results === []) : ?>
                    <p class="rl-lead">Ujian itu belum ada di daftar kami. Coba kata lain, misalnya CPNS, TKA, atau IELTS.</p>
                <?php else : ?>
                    <ul class="rl-kartu-ujian">
                        <?php foreach ($results as $category) : ?>
                            <?php get_template_part('template-parts/kartu-kategori', args: ['category' => $category, 'show_path' => true]); ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php rl_theme_room_grid('h2'); ?>
    </div>
</section>
<?php
get_footer();
