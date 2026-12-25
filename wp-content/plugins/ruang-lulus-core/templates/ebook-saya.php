<?php

/**
 * E-book milik akun ini, dan yang terbuka karena paket Pro.
 *
 * @var array{owned: list<object{ebook: \RuangLulus\Core\Store\Ebook, created_at: string}>, included: list<\RuangLulus\Core\Store\Ebook>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Store\Download;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\PrivateFiles;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['owned' => $owned, 'included' => $included] = $data;
$row = static function (Ebook $ebook, string $note): void {
    $isReady = PrivateFiles::path($ebook->file) !== null;
    ?>
    <li>
        <div>
            <strong><?php echo esc_html($ebook->title); ?></strong>
            <span><?php echo esc_html(implode(', ', array_filter([$ebook->format(), $ebook->fileSize > 0 ? (string) size_format($ebook->fileSize) : '', $note]))); ?></span>
        </div>
        <?php if ($isReady) : ?>
            <a class="rl-btn" href="<?php echo esc_url(Download::url($ebook)); ?>">Unduh<span class="rl-sr"> <?php echo esc_html($ebook->title); ?></span></a>
        <?php else : ?>
            <em>File sedang disiapkan</em>
        <?php endif; ?>
    </li>
    <?php
};
?>
<div class="rl-ebook-saya">
    <?php if ($owned === [] && $included === []) : ?>
        <div class="rl-siap">
            <h2>Rak bukumu masih kosong</h2>
            <p>E-book yang kamu beli tersimpan di sini dan bisa diunduh lagi kapan saja.</p>
            <a class="rl-btn" href="<?php echo esc_url(EbookType::url()); ?>">Lihat e-book</a>
        </div>
    <?php endif; ?>
    <?php if ($owned !== []) : ?>
        <ul class="rl-rak">
            <?php foreach ($owned as $item) : ?>
                <?php $row($item->ebook, 'didapat ' . Time::show($item->created_at, 'j F Y')); ?>
            <?php endforeach; ?>
        </ul>
        <p class="rl-rak-catatan">E-book ini untuk kamu pakai sendiri. Tolong jangan dibagikan atau dijual lagi, supaya kami bisa terus menulis.</p>
    <?php endif; ?>
    <?php if ($included !== []) : ?>
        <h2>Termasuk dalam paket Pro</h2>
        <p>Bisa diunduh selama paket Pro-mu aktif.</p>
        <ul class="rl-rak"><?php foreach ($included as $ebook) { $row($ebook, ''); } ?></ul>
    <?php endif; ?>
</div>
