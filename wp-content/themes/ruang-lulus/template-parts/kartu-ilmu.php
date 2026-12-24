<?php

/** Satu kartu materi. Dipakai di dalam loop WordPress. */

declare(strict_types=1);

use RuangLulus\Core\Support\Time;
?>
<li>
    <a href="<?php the_permalink(); ?>">
        <?php rl_theme_knowledge_image(); ?>
        <div>
            <h2><?php the_title(); ?></h2>
            <p><?php echo esc_html(wp_trim_words(get_the_excerpt(), 24)); ?></p>
            <small><?php echo esc_html(Time::show((string) get_post_time('Y-m-d H:i:s', true), 'j F Y')); ?></small>
        </div>
    </a>
</li>
