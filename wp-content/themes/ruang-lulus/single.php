<?php

declare(strict_types=1);

use RuangLulus\Core\Support\Time;

get_header();
the_post();
rl_theme_page_header(get_the_title(), 'Terbit ' . Time::show((string) get_post_time('Y-m-d H:i:s', true), 'j F Y') . ', diperbarui ' . Time::show((string) get_post_modified_time('Y-m-d H:i:s', true), 'j F Y'));
?>
<article class="rl-band rl-band-rapat">
    <div class="rl-w rl-konten">
        <?php
        the_post_thumbnail('large');
        the_content();
        wp_link_pages();
        echo rl_share_html(get_the_title(), (string) get_permalink()), rl_newsletter_html();
        ?>
    </div>
</article>
<?php
get_footer();
