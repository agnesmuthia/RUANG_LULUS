<?php

/** Penjelasan fitur berbayar untuk yang belum bisa membukanya. @var array{tier: RuangLulus\Core\Access\Tier, title: string, points: list<string>, termId: int} $data */

declare(strict_types=1);

use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;

defined('ABSPATH') || exit;

['tier' => $tier, 'title' => $title, 'points' => $points, 'termId' => $termId] = $data;
?>
<section class="rl-tawaran">
    <h2><?php echo esc_html($title); ?></h2>
    <ul>
        <?php foreach ($points as $point) : ?>
            <li><?php echo esc_html($point); ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if (PaymentSettings::isOpen()) : ?>
        <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url($tier, $termId)); ?>">Pilih <?php echo esc_html($tier->label()); ?></a></p>
    <?php else : ?>
        <p><small>Pembelian <?php echo esc_html($tier->label()); ?> belum dibuka.</small></p>
    <?php endif; ?>
</section>
