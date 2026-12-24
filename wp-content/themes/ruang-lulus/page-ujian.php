<?php

/** Halaman /ujian/: tanpa menu dan kaki situs supaya siswa fokus pada soal. */

declare(strict_types=1);

the_post();
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#17195C">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="rl">
<main id="isi">
    <?php the_content(); ?>
</main>
</div>
<?php wp_footer(); ?>
</body>
</html>
