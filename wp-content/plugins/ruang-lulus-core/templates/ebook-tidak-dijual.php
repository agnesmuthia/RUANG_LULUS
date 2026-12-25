<?php

/** @var array{ebook: \RuangLulus\Core\Store\Ebook|null} $data */

declare(strict_types=1);

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\Library;

defined('ABSPATH') || exit;

$ebook = $data['ebook'];
$isMine = $ebook !== null && Library::canDownload(get_current_user_id(), $ebook);
?>
<div class="rl-siap">
    <h2><?php echo $isMine ? 'E-book ini sudah ada di akunmu' : 'E-book ini tidak dijual di halaman ini'; ?></h2>
    <p><?php echo $isMine ? 'Kamu bisa mengunduhnya kapan saja tanpa membayar lagi.' : 'Lihat halaman e-booknya untuk cara mendapatkannya.'; ?></p>
    <a class="rl-btn" href="<?php echo esc_url($isMine ? Pages::url('e-book-saya') : ($ebook->url ?? EbookType::url())); ?>"><?php echo $isMine ? 'Buka E-book saya' : 'Buka halaman e-book'; ?></a>
</div>
