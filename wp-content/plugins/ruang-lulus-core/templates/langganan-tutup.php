<?php

declare(strict_types=1);

use RuangLulus\Core\Front\Pages;

defined('ABSPATH') || exit;
?>
<div class="rl-form">
    <h2>Pembelian belum dibuka</h2>
    <p>Paket Premium dan Pro belum bisa dibeli. Sementara itu, Paket 1 dan semua materi gratis tetap bisa kamu pakai.</p>
    <p><a class="rl-btn" href="<?php echo esc_url(Pages::url('simulasi')); ?>">Mulai berlatih</a></p>
</div>
