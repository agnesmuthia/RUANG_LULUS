<?php

declare(strict_types=1);

?>
<div class="rl-tt">
    <div>
        <h1><?php the_title(); ?></h1>
        <p class="rl-hero-p"><?php echo esc_html(get_the_excerpt()); ?></p>
    </div>
    <?php rl_theme_svg('img/tentang'); ?>
</div>
