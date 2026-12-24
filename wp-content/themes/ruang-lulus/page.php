<?php

declare(strict_types=1);

get_header();
the_post();

// Dasbor punya kepala halaman sendiri berisi sapaan.
$isDashboard = rl_is_page('dasbor');
$isApp = rl_is_private_page();

if (! $isDashboard) {
    rl_theme_page_header(get_the_title());
}
?>
<div class="rl-band rl-band-rapat">
    <div class="rl-w <?php echo $isApp ? 'rl-aplikasi' : 'rl-konten'; ?>">
        <?php the_content(); ?>
    </div>
</div>
<?php
get_footer();
