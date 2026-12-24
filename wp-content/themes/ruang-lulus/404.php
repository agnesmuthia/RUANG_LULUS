<?php

declare(strict_types=1);

get_header();
rl_theme_page_header('Ruangan ini tidak ada', 'Alamatnya mungkin salah ketik atau halamannya sudah dipindahkan. Cari ujianmu di sini.');
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php get_template_part('template-parts/cari'); ?>
    </div>
</section>
<?php
get_footer();
