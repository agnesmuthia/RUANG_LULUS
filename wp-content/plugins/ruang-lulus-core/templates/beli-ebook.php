<?php

/**
 * Memesan satu e-book: cara bayar, voucher, dan ringkasan pesanan.
 *
 * @var array{ebook: \RuangLulus\Core\Store\Ebook, price: int, methods: list<\RuangLulus\Core\Payments\PaymentMethod>, needsGuardian: bool, voucher: array{row: object|null, code: string, error: string}} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Vouchers\Vouchers;

defined('ABSPATH') || exit;

['ebook' => $ebook, 'price' => $price, 'methods' => $methods, 'needsGuardian' => $needsGuardian, 'voucher' => $voucher] = $data;
$cut = $voucher['row'] === null ? 0 : Vouchers::discount($voucher['row'], $price);
?>
<div class="rl-pesan-paket">
    <?php if (! PaymentSettings::isOpen()) : ?>
        <p class="rl-pesan">Mode uji: pembelian belum dibuka untuk umum. Halaman ini hanya terlihat oleh pengelola dan akun penguji.</p>
    <?php endif; ?>
    <?php View::alert(); ?>
    <?php if ($methods === []) : ?>
        <p class="rl-pesan">Cara bayar belum diisi. Pengelola mengisinya di RUANG LULUS &gt; Pembayaran.</p>
    <?php else : ?>
        <form method="post" action="<?php echo esc_url(Checkout::ebookUrl($ebook)); ?>">
            <?php View::action('pesan'); ?>
            <input type="hidden" name="beli_ebook" value="<?php echo esc_attr((string) $ebook->id); ?>">
            <div class="rl-pesan-isi">
                <section>
                    <h2><?php echo esc_html($ebook->title); ?></h2>
                    <p><?php echo esc_html(implode(', ', array_filter(["E-book {$ebook->format()}", $ebook->pages > 0 ? "{$ebook->pages} halaman" : '', 'bisa diunduh lagi kapan saja dari akunmu']))); ?>.</p>
                    <?php echo View::render('pilihan-cara-bayar', ['methods' => $methods]); ?>
                </section>
                <?php echo View::render('isian-voucher', ['voucher' => $voucher]); ?>
            </div>
            <aside>
                <h2>Ringkasan pesanan</h2>
                <dl>
                    <div><dt>Harga</dt><dd><?php echo esc_html(Plan::rupiah($ebook->due())); ?></dd></div>
                    <?php if ($price < $ebook->due()) : ?>
                        <div><dt>Diskon member</dt><dd><?php echo esc_html('-' . Plan::rupiah($ebook->due() - $price)); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($cut > 0) : ?>
                        <div><dt>Voucher <?php echo esc_html($voucher['code']); ?></dt><dd><?php echo esc_html('-' . Plan::rupiah($cut)); ?></dd></div>
                    <?php endif; ?>
                    <div><dt>Kode unik</dt><dd>Rp1 sampai Rp999</dd></div>
                    <div class="is-total"><dt>Total</dt><dd><?php echo esc_html(Plan::rupiah($price - $cut)); ?></dd></div>
                </dl>
                <p><small>Belum termasuk kode unik. Jumlah pastinya tampil setelah pesanan dibuat.</small></p>
                <?php if ($needsGuardian) : ?>
                    <label class="rl-setuju"><input type="checkbox" name="izin" value="1" required> <span>Orang tua atau waliku tahu dan mengizinkan pembelian ini.</span></label>
                <?php endif; ?>
                <button class="rl-btn">Buat pesanan</button>
                <p><small>
                    E-book ini untuk dipakai sendiri, bukan dibagikan atau dijual lagi.
                    <?php if (Registration::termsUrl() !== '') : ?>
                        Dengan memesan, kamu menyetujui <a href="<?php echo esc_url(Registration::termsUrl()); ?>">Syarat Layanan</a>.
                    <?php endif; ?>
                </small></p>
            </aside>
        </form>
    <?php endif; ?>
</div>
