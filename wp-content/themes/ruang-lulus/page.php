<?php

declare(strict_types=1);

get_header();
the_post();

// Dasbor dan hasil punya kepala halaman sendiri di dalam isinya.
$guideExam = rl_guide_exam();
$isApp = $guideExam !== null || rl_is_private_page() || rl_is_page('simulasi') || rl_is_page('materi');

// Pemesanan e-book memakai halaman yang sama dengan langganan.
$isEbookOrder = rl_is_page('langganan') && isset($_GET['ebook']);

if (! rl_is_page('dasbor') && ! rl_is_page('hasil')) {
    rl_theme_page_header($isEbookOrder ? 'Beli e-book' : get_the_title(), rl_is_page('simulasi') ? get_the_excerpt() : '', $guideExam === null ? [] : [...rl_category_ancestors($guideExam), $guideExam]);
}
?>
<div class="rl-band rl-band-rapat">
    <div class="rl-w <?php echo $isApp ? 'rl-aplikasi' : 'rl-konten'; ?>">
        <?php the_content(); ?>
    </div>
</div>
<?php
get_footer();
