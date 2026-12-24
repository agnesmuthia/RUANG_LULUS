<?php

declare(strict_types=1);

?>
<ul class="rl-kartu-ujian">
    <?php while (have_posts()) : ?>
        <?php the_post(); ?>
        <li>
            <a href="<?php the_permalink(); ?>">
                <h3><?php the_title(); ?></h3>
                <p><?php echo esc_html(wp_trim_words(get_the_excerpt(), 22)); ?></p>
                <small><?php echo esc_html(get_the_date('j F Y')); ?></small>
            </a>
        </li>
    <?php endwhile; ?>
</ul>
<?php
the_posts_pagination(['prev_text' => 'Sebelumnya', 'next_text' => 'Berikutnya']);
