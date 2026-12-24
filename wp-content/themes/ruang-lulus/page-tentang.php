<?php

/** Halaman /tentang/. Judul, kalimat pembuka (Kutipan), dan seluruh isinya diedit lewat Halaman di wp-admin. */

declare(strict_types=1);

get_header();
the_post();
the_content();
get_footer();
