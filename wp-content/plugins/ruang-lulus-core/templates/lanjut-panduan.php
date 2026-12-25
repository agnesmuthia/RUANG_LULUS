<?php

/** Kolom samping halaman panduan: tautan ke panduan lain dan paket soal. Di HP letaknya di bawah isi. */

declare(strict_types=1);

use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;

defined('ABSPATH') || exit;

$exam = CivilGuide::exam();
?>
<aside class="rl-lanjut-panduan" aria-labelledby="rl-lanjut-panduan">
    <h2 id="rl-lanjut-panduan">Lanjutkan belajar</h2>
    <?php echo View::render('tautan-panduan'); ?>
    <?php if ($exam !== null) : ?>
        <a class="rl-btn" href="<?php echo esc_url("{$exam->url}#paket"); ?>">Simulasi dan paket soal CPNS</a>
    <?php endif; ?>
</aside>
