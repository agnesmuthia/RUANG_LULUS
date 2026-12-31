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
    <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url($tier, $termId)); ?>"><?php echo esc_html((PaymentSettings::canOrder() ? 'Pilih ' : 'Lihat paket ') . $tier->label()); ?></a></p>
</section>
