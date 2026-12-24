<?php

/** Halaman depan Pojok Ilmu dan setiap rubriknya. */

declare(strict_types=1);

$current = is_tax() ? get_queried_object() : null;
$rubrics = rl_rubrics();

get_header();
rl_theme_page_header(
    $current->name ?? 'Pojok Ilmu',
    $current !== null ? $current->description : 'Sejarah, fakta unik, dan materi pelajaran. Dibaca sebentar, berguna juga saat ujian.',
);
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php if ($rubrics !== []) : ?>
            <nav class="rl-ilmu-pilih" aria-label="Rubrik Pojok Ilmu">
                <a href="<?php echo esc_url(rl_knowledge_url()); ?>"<?php echo $current === null ? ' aria-current="page"' : ''; ?>>Semua</a>
                <?php foreach ($rubrics as $rubric) : ?>
                    <a href="<?php echo esc_url(get_term_link($rubric)); ?>"<?php echo $rubric->term_id === $current?->term_id ? ' aria-current="page"' : ''; ?>><?php echo esc_html($rubric->name); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php if (have_posts()) : ?>
            <ul class="rl-ilmu">
                <?php
                while (have_posts()) {
                    the_post();
                    get_template_part('template-parts/kartu-ilmu');
                }
                ?>
            </ul>
            <?php the_posts_pagination(['prev_text' => 'Sebelumnya', 'next_text' => 'Berikutnya']); ?>
        <?php else : ?>
            <div class="rl-siap">
                <h2>Tulisan pertama sedang disiapkan</h2>
                <p>Sambil menunggu, kamu bisa berlatih atau meminta contoh soal yang ingin dibahas.</p>
                <a class="rl-btn" href="<?php echo esc_url(add_query_arg('perihal', 'soal', rl_url('kontak'))); ?>">Minta contoh soal</a>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
