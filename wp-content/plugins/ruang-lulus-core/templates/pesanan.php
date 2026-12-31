<?php

/**
 * Satu pesanan: jumlah yang dibayar dan tombol menuju halaman pembayaran.
 *
 * @var array{order: object} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\Midtrans;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Payments\PaymentMethod;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Support\Time;
use RuangLulus\Core\Vouchers\Vouchers;

defined('ABSPATH') || exit;

$order = $data['order'];
$status = OrderStatus::from($order->status);
$method = PaymentMethod::from($order->method);
$isExpired = OrderRepository::isExpired($order);
$canPay = $status->canBeClaimed() && ! $isExpired;
$deadline = gmdate('Y-m-d H:i:s', (int) strtotime("{$order->created_at} UTC") + OrderRepository::VALID_HOURS * HOUR_IN_SECONDS);
$isEbook = (int) $order->ebook_id > 0;
$ebook = $isEbook ? EbookRepository::find((int) $order->ebook_id) : null;
$again = $isEbook ? ($ebook->url ?? Pages::url('e-book-saya')) : Checkout::url(Tier::tryFrom((int) $order->tier));
?>
<div class="rl-pesan-paket">
    <?php View::alert(); ?>
    <div class="rl-pesan-bayar">
        <div class="rl-pesan-isi">
            <section>
                <?php if ($status === OrderStatus::Paid) : ?>
                    <h2><?php echo $isEbook ? 'E-bookmu siap diunduh' : 'Paketmu sudah aktif'; ?></h2>
                    <p>Pembayaranmu sudah kami terima. Selamat belajar.</p>
                    <p><a class="rl-btn" href="<?php echo esc_url(Pages::url($isEbook ? 'e-book-saya' : 'simulasi')); ?>"><?php echo $isEbook ? 'Buka E-book saya' : 'Mulai simulasi'; ?></a></p>
                <?php elseif ($status === OrderStatus::Claimed) : ?>
                    <h2>Pembayaranmu sedang diperiksa</h2>
                    <p><?php echo esc_html("Kami mencocokkan pembayaran atas nama {$order->payer_name}."); ?></p>
                    <p><?php echo $isEbook ? 'E-bookmu bisa diunduh' : 'Paketmu aktif'; ?> setelah uangnya terlihat masuk. Kami mengabarimu lewat email.</p>
                <?php elseif ($status === OrderStatus::Cancelled || $isExpired) : ?>
                    <h2>Pesanan ini sudah tidak berlaku</h2>
                    <p>Jangan membayar memakai jumlah di pesanan ini. Kalau sudah telanjur membayar, <a href="<?php echo esc_url(Pages::url('kontak')); ?>">hubungi kami</a> dan sebutkan nomor pesanannya.</p>
                    <p><a class="rl-btn" href="<?php echo esc_url($again); ?>">Buat pesanan baru</a></p>
                <?php elseif ($method === PaymentMethod::Midtrans) : ?>
                    <h2>Menunggu pembayaran</h2>
                    <p class="rl-pesan-jumlah"><strong><?php echo esc_html(Plan::rupiah((int) $order->amount)); ?></strong></p>
                    <p>Selesaikan pembayaran di halaman pembayaran sebelum <?php echo esc_html(Time::show($deadline, 'l, j F Y, H.i')); ?>. Paketmu terbuka otomatis setelah uang masuk.</p>
                    <?php if (Midtrans::isPayPage($order->pay_url)) : ?>
                        <p><a class="rl-btn" href="<?php echo esc_url($order->pay_url); ?>">Bayar sekarang</a></p>
                    <?php endif; ?>
                    <p><a href="<?php echo esc_url(Checkout::orderUrl($order)); ?>">Sudah membayar? Cek status</a></p>
                <?php else : ?>
                    <h2>Cara bayar ini sudah tidak dipakai</h2>
                    <p>Sekarang pembayaran dilakukan otomatis. Kalau sudah telanjur membayar, <a href="<?php echo esc_url(Pages::url('kontak')); ?>">hubungi kami</a> dan sebutkan nomor pesanannya.</p>
                    <p><a class="rl-btn" href="<?php echo esc_url($again); ?>">Buat pesanan baru</a></p>
                <?php endif; ?>
            </section>
        </div>
        <aside>
            <h2>Ringkasan pesanan</h2>
            <dl>
                <div><dt>Nomor</dt><dd><?php echo esc_html($order->code); ?></dd></div>
                <div><dt>Pesanan</dt><dd><?php echo esc_html(OrderRepository::title($order)); ?></dd></div>
                <?php if (! $isEbook) : ?>
                    <div><dt>Durasi</dt><dd><?php echo esc_html(Plan::durationOf((int) $order->days)); ?></dd></div>
                <?php endif; ?>
                <div><dt>Harga</dt><dd><?php echo esc_html(Plan::rupiah((int) $order->price)); ?></dd></div>
                <?php if ((int) $order->discount > 0) : ?>
                    <div><dt>Voucher <?php echo esc_html(Vouchers::find((int) $order->voucher_id)->code ?? ''); ?></dt><dd><?php echo esc_html('-' . Plan::rupiah((int) $order->discount)); ?></dd></div>
                <?php endif; ?>
                <?php if ((int) $order->amount > (int) $order->price - (int) $order->discount) : ?>
                    <div><dt>Kode unik</dt><dd><?php echo esc_html(Plan::rupiah((int) $order->amount - (int) $order->price + (int) $order->discount)); ?></dd></div>
                <?php endif; ?>
                <div class="is-total"><dt>Total</dt><dd><?php echo esc_html(Plan::rupiah((int) $order->amount)); ?></dd></div>
            </dl>
            <p><small>Status: <?php echo esc_html($isExpired ? 'Kedaluwarsa' : $status->label()); ?></small></p>
            <?php if ($canPay) : ?>
                <p><a href="<?php echo esc_url($again); ?>">Ubah pesanan</a></p>
            <?php endif; ?>
        </aside>
    </div>
</div>
