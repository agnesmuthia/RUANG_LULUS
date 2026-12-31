<?php

/** Belum bisa memesan: kelebihan dan harga paket tetap bisa dilihat. @var array{termId: int} $data */

declare(strict_types=1);

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;
?>
<div class="rl-pesan-paket">
    <p class="rl-pesan">Pembelian belum dibuka. Lihat dulu kelebihan tiap paket di bawah ini. Sementara itu, Paket 1 dan semua materi gratis tetap bisa kamu pakai. <a href="<?php echo esc_url(Pages::url('simulasi')); ?>">Mulai berlatih</a></p>
    <?php echo View::render('pilihan-paket', ['termId' => $data['termId']]); ?>
</div>
