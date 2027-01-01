<?php

/** Satu materi. */

declare(strict_types=1);

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Support\Time;

get_header();
the_post();

$exam = rl_lesson_exam();
$related = new WP_Query([
    'post_type' => Article::NAME,
    'posts_per_page' => 3,
    'post__not_in' => [get_the_ID()],
    'no_found_rows' => true,
    'orderby' => ['menu_order' => 'ASC'],
    'tax_query' => $exam === null ? [] : [['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $exam->id]],
]);
// Kategori yang disembunyikan admin bernilai null, jadi tautannya tidak ikut tampil.
$exams = array_filter(array_map(
    static fn (WP_Term $term): ?RuangLulus\Core\Catalog\Category => RuangLulus\Core\Catalog\Catalog::find($term->term_id),
    get_the_terms(get_the_ID(), CategoryTaxonomy::NAME) ?: [],
));
?>
<div class="rl-kepala">
    <div class="rl-w rl-ilmu-kepala">
        <nav class="rl-remah" aria-label="Lokasi halaman">
            <a href="<?php echo esc_url(rl_knowledge_url()); ?>">Materi</a>
            <?php if ($exam !== null) : ?>
                <a href="<?php echo esc_url(rl_lessons_url($exam)); ?>"><?php echo esc_html($exam->name); ?></a>
            <?php endif; ?>
        </nav>
        <h1><?php the_title(); ?></h1>
        <p>Terbit <?php echo esc_html(Time::show((string) get_post_time('Y-m-d H:i:s', true), 'j F Y')); ?></p>
    </div>
</div>
<article class="rl-band rl-band-rapat">
    <div class="rl-w rl-konten">
        <?php
        the_post_thumbnail('large');
        the_content();
        wp_link_pages();
        ?>
        <?php if ($exams !== []) : ?>
            <p class="rl-ilmu-latihan">Berguna untuk
                <?php foreach (array_values($exams) as $index => $target) : ?><?php echo $index > 0 ? ', ' : ''; ?><a href="<?php echo esc_url($target->url); ?>"><?php echo esc_html($target->name); ?></a><?php endforeach; ?>.
                <a href="<?php echo esc_url(rl_url('simulasi')); ?>">Coba latihannya</a></p>
        <?php endif; ?>
        <?php echo rl_ad_html(array_values($exams)[0] ?? null); ?>
        <?php echo rl_share_html(get_the_title(), (string) get_permalink()); ?>
    </div>
    <?php if ($related->have_posts()) : ?>
        <aside class="rl-w rl-ilmu-lain">
            <p class="rl-ilmu-lain-judul">Baca juga</p>
            <ul class="rl-ilmu">
                <?php
                while ($related->have_posts()) {
                    $related->the_post();
                    get_template_part('template-parts/kartu-ilmu');
                }
                wp_reset_postdata();
                ?>
            </ul>
        </aside>
    <?php endif; ?>
</article>
<?php
get_footer();
