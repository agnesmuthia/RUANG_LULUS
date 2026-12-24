<?php

declare(strict_types=1);

get_header();
the_post();
rl_theme_page_header(get_the_title(), 'Terbit ' . get_the_date('j F Y') . ', diperbarui ' . get_the_modified_date('j F Y'));
?>
<article class="rl-band rl-band-rapat">
    <div class="rl-w rl-konten">
        <?php
        the_post_thumbnail('large');
        the_content();
        wp_link_pages();
        ?>
    </div>
</article>
<?php
get_footer();
