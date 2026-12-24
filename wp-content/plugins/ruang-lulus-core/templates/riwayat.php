<?php

/** @var array{attempts: list<object>} $data */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;
?>
<div class="rl-rapor">
    <h1>Riwayat latihan</h1>
    <?php if ($data['attempts'] === []) : ?>
        <div class="rl-siap">
            <h2>Belum ada hasil</h2>
            <p>Setiap simulasi dan latihan yang kamu selesaikan tercatat di sini, lengkap dengan pembahasannya.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url('simulasi')); ?>">Pilih latihan</a>
        </div>
    <?php else : ?>
        <ul class="rl-riwayat">
            <?php foreach ($data['attempts'] as $attempt) : ?>
                <li>
                    <a href="<?php echo esc_url(ExamForms::url('hasil', (int) $attempt->id)); ?>">
                        <strong><?php echo esc_html($attempt->title ?? 'Latihan ' . (Catalog::find((int) $attempt->term_id)->name ?? '')); ?></strong>
                        <span><?php echo esc_html(Time::show($attempt->submitted_at, 'j F Y, H.i')); ?></span>
                        <?php if ($attempt->percent !== null) : ?>
                            <em><?php echo esc_html("{$attempt->percent}%"); ?></em>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
