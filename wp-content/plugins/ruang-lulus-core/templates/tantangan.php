<?php

/**
 * Satu tantangan: tombol mulai, lanjut, atau hasilnya.
 *
 * @var array{row: array<string, mixed>, exam: RuangLulus\Core\Catalog\Category, isMain?: bool} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;

defined('ABSPATH') || exit;

['row' => $row, 'exam' => $exam] = $data;
$isMain = $data['isMain'] ?? false;
$attempt = $row['attempt'];
$isDone = $attempt?->status === 'submitted';
$next = $row['kind'] === StudyKind::Daily ? 'Soal baru besok.' : 'Soal baru hari Senin.';
?>
<div class="rl-tantangan<?php echo $isDone ? ' is-beres' : ''; ?>">
    <h3><?php echo esc_html($row['kind']->label()); ?></h3>
    <p>
        <?php
        echo esc_html(match (true) {
            $isDone => "Selesai, {$row['points']} XP. {$next}",
            $row['kind'] === StudyKind::Special => "{$row['size']} soal tingkat Advanced dan Expert, bonus {$row['bonus']} XP.",
            default => "{$row['size']} soal {$exam->name}, bonus {$row['bonus']} XP.",
        });
        ?>
    </p>
    <?php if ($isDone) : ?>
        <a class="rl-tautan" href="<?php echo esc_url(ExamForms::url('hasil', (int) $attempt->id)); ?>">Lihat pembahasan</a>
    <?php elseif ($attempt !== null) : ?>
        <a class="rl-btn" href="<?php echo esc_url(ExamForms::url('ujian', (int) $attempt->id)); ?>">Lanjutkan</a>
    <?php elseif ($row['isOpen']) : ?>
        <form method="post" action="<?php echo esc_url(Pages::url('pencapaian')); ?>">
            <?php View::action('mulai_tantangan'); ?>
            <input type="hidden" name="tantangan" value="<?php echo esc_attr($row['kind']->value); ?>">
            <input type="hidden" name="kategori" value="<?php echo esc_attr((string) $exam->id); ?>">
            <button class="rl-btn<?php echo $isMain ? '' : ' garis'; ?>" aria-label="<?php echo esc_attr("Mulai {$row['kind']->label()}"); ?>">Mulai</button>
        </form>
    <?php elseif (PaymentSettings::isOpen()) : ?>
        <a class="rl-tautan" href="<?php echo esc_url(Checkout::url($row['tier'], $exam->id)); ?>">Buka dengan <?php echo esc_html($row['tier']->label()); ?></a>
    <?php else : ?>
        <p><small>Untuk member <?php echo esc_html($row['tier']->label()); ?>.</small></p>
    <?php endif; ?>
</div>
