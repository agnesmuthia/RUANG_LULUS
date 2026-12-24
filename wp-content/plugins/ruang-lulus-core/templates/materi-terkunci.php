<?php

/** @var array{isPartial: bool, excerpt: string} $data */

declare(strict_types=1);

use RuangLulus\Core\Front\Pages;

defined('ABSPATH') || exit;
?>
<?php if (! $data['isPartial'] && $data['excerpt'] !== '') : ?>
    <p><?php echo esc_html($data['excerpt']); ?></p>
<?php endif; ?>
<div class="rl-kunci">
    <h2><?php echo $data['isPartial'] ? 'Lanjutan materi ini untuk member' : 'Materi ini untuk member'; ?></h2>
    <p><?php echo $data['isPartial'] ? 'Kamu sudah membaca bagian gratisnya. Member membaca materi ini sampai selesai, ditambah semua paket soal.' : 'Member membaca semua materi lanjutan dan mengerjakan semua paket soal.'; ?></p>
    <?php if (! is_user_logged_in()) : ?>
        <p><a class="rl-btn" href="<?php echo esc_url(Pages::url('masuk')); ?>">Masuk</a></p>
    <?php else : ?>
        <p><small>Pembelian member belum dibuka.</small></p>
    <?php endif; ?>
</div>
