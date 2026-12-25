<?php

/** @var array{isPartial: bool, excerpt: string, count: int, termId: int, label?: string} $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;

defined('ABSPATH') || exit;

$exam = Lessons::examOf($data['termId'])?->name;
$premium = $exam === null ? 'Premium' : "Premium untuk {$exam}";
?>
<?php if (! $data['isPartial'] && $data['excerpt'] !== '') : ?>
    <p><?php echo esc_html($data['excerpt']); ?></p>
<?php endif; ?>
<div class="rl-kunci">
    <h2><?php echo esc_html(match (true) {
        $data['isPartial'] => 'Lanjutan materi ini khusus Premium dan Pro',
        isset($data['label']) => "{$data['label']} khusus Premium dan Pro",
        $data['count'] > 1 => "{$data['count']} materi ini khusus Premium dan Pro",
        default => 'Materi ini khusus Premium dan Pro',
    }); ?></h2>
    <p><?php echo esc_html(($data['isPartial'] ? 'Kamu sudah membaca bagian gratisnya. ' : '') . "Paket {$premium} atau Pro membukanya, lengkap dengan paket soalnya."); ?></p>
    <?php if (! is_user_logged_in()) : ?>
        <p>
            <a class="rl-btn" href="<?php echo esc_url(add_query_arg('lanjut', "materi-{$data['termId']}", Pages::url('masuk'))); ?>">Masuk</a>
            <a href="<?php echo esc_url(Pages::url('materi') . '#rl-banding'); ?>">Lihat pilihan paket</a>
        </p>
    <?php elseif (PaymentSettings::isOpen()) : ?>
        <p>
            <a class="rl-btn" href="<?php echo esc_url(Checkout::url(Tier::Premium, $data['termId'])); ?>">Pilih Premium</a>
            <a href="<?php echo esc_url(Pages::url('materi') . '#rl-banding'); ?>">Lihat pilihan paket</a>
        </p>
    <?php else : ?>
        <p><small>Pembelian Premium dan Pro belum dibuka.</small></p>
    <?php endif; ?>
</div>
