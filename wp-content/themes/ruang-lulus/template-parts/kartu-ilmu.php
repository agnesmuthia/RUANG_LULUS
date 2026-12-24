<?php

/** Satu kartu tulisan Pojok Ilmu. Dipakai di dalam loop WordPress. */

declare(strict_types=1);

use RuangLulus\Core\Support\Time;

$rubric = rl_rubric_of();
?>
<li>
    <a href="<?php the_permalink(); ?>">
        <?php rl_theme_knowledge_image($rubric); ?>
        <div>
            <?php if ($rubric !== null) : ?>
                <span class="rl-ilmu-rubrik"><?php echo esc_html($rubric->name); ?></span>
            <?php endif; ?>
            <h2><?php the_title(); ?></h2>
            <p><?php echo esc_html(wp_trim_words(get_the_excerpt(), 24)); ?></p>
            <small><?php echo esc_html(Time::show((string) get_post_time('Y-m-d H:i:s', true), 'j F Y')); ?></small>
        </div>
    </a>
</li>
