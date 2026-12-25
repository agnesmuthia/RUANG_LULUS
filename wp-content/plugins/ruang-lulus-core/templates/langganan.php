<?php

/**
 * Memilih paket, durasi, dan cara bayar, dengan ringkasan pesanan di sampingnya.
 *
 * @var array{tier: \RuangLulus\Core\Access\Tier, plans: list<\RuangLulus\Core\Plans\Plan>, exams: list<\RuangLulus\Core\Catalog\Category>, methods: list<\RuangLulus\Core\Payments\PaymentMethod>, needsGuardian: bool, orders: list<object>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;

defined('ABSPATH') || exit;

['tier' => $tier, 'plans' => $plans, 'exams' => $exams, 'methods' => $methods, 'needsGuardian' => $needsGuardian, 'orders' => $orders] = $data;

$chosen = array_find($plans, static fn (Plan $plan): bool => (string) $plan->id === FormState::old('durasi')) ?? $plans[0] ?? null;
$monthly = array_find($plans, static fn (Plan $plan): bool => $plan->days === 30);
/** Penghematan nyata dibanding membayar bulanan selama 12 bulan. */
$saving = static fn (Plan $plan): int => $plan->days === 365 && $monthly !== null ? max(0, 12 * $monthly->due() - $plan->due()) : 0;
$isReady = $chosen !== null && $exams !== [] && $methods !== [];
$orders = array_filter($orders, static fn (object $order): bool => $order->status !== OrderStatus::Cancelled->value && ! OrderRepository::isExpired($order));
?>
<div class="rl-pesan-paket">
    <?php if (! PaymentSettings::isOpen()) : ?>
        <p class="rl-pesan">Pembelian belum dibuka. Halaman ini hanya terlihat oleh pengelola untuk dicoba.</p>
    <?php endif; ?>
    <?php View::alert(); ?>

    <nav class="rl-pilah" aria-label="Pilih paket">
        <?php foreach ([Tier::Premium, Tier::Pro] as $option) : ?>
            <a href="<?php echo esc_url(Checkout::url($option)); ?>"<?php echo $option === $tier ? ' aria-current="page"' : ''; ?>><?php echo esc_html($option->label()); ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (! $isReady) : ?>
        <p class="rl-pesan"><?php echo esc_html(match (true) {
            $exams === [] => 'Paket soal member belum terbit, jadi belum ada yang bisa dibeli.',
            $chosen === null => "Paket {$tier->label()} sedang tidak dijual.",
            default => 'Cara bayar belum diisi. Pengelola mengisinya di RUANG LULUS > Pembayaran.',
        }); ?></p>
    <?php else : ?>
        <form method="post" action="<?php echo esc_url(Checkout::url($tier)); ?>" data-rl-pesan>
            <?php View::action('pesan'); ?>
            <div class="rl-pesan-isi">
                <section>
                    <h2>Paket <?php echo esc_html($tier->label()); ?></h2>
                    <p><?php echo $tier->coversAllExams() ? 'Berlaku untuk semua ujian di Ruang Lulus.' : 'Berlaku untuk satu ujian yang kamu pilih.'; ?></p>
                    <?php ['total' => $total, 'ready' => $open, 'coming' => $coming] = ExamRepository::civilPackets($tier); ?>
                    <?php if ($open !== '') : ?>
                        <p><?php echo esc_html("Untuk CPNS: {$total} paket. Sekarang terbuka {$open}" . ($coming === '' ? '.' : ". {$coming} masih ditulis dan dibuka bertahap.")); ?></p>
                    <?php endif; ?>
                    <?php if (! $tier->coversAllExams()) : ?>
                        <div class="rl-isian">
                            <label for="rl-ujian">Ujian</label>
                            <select name="ujian" id="rl-ujian" required>
                                <?php foreach ($exams as $exam) : ?>
                                    <option value="<?php echo esc_attr((string) $exam->id); ?>"<?php selected(FormState::old('ujian'), (string) $exam->id); ?>><?php echo esc_html($exam->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <fieldset class="rl-pilihan-bayar">
                        <legend>Durasi</legend>
                        <?php foreach ($plans as $plan) : ?>
                            <label>
                                <input type="radio" name="durasi" value="<?php echo esc_attr((string) $plan->id); ?>" required<?php checked($plan === $chosen); ?>
                                    data-nama="<?php echo esc_attr($plan->duration()); ?>" data-harga="<?php echo esc_attr(Plan::rupiah($plan->due())); ?>">
                                <span>
                                    <strong><?php echo esc_html($plan->duration()); ?></strong>
                                    <?php if ($saving($plan) > 0) : ?>
                                        <em>Hemat <?php echo esc_html(Plan::rupiah($saving($plan))); ?></em>
                                    <?php endif; ?>
                                </span>
                                <span>
                                    <?php if ($plan->salePrice !== null) : ?>
                                        <s><span class="rl-sr">Harga biasa </span><?php echo esc_html(Plan::rupiah($plan->price)); ?></s>
                                    <?php endif; ?>
                                    <b><?php echo esc_html(Plan::rupiah($plan->due())); ?></b>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                </section>
                <section>
                    <fieldset class="rl-pilihan-bayar">
                        <legend>Cara bayar</legend>
                        <?php foreach ($methods as $index => $method) : ?>
                            <label>
                                <input type="radio" name="cara" value="<?php echo esc_attr($method->value); ?>" required<?php checked(FormState::old('cara') === '' ? $index === 0 : FormState::old('cara') === $method->value); ?>>
                                <span><strong><?php echo esc_html($method->label()); ?></strong><small><?php echo esc_html($method->help()); ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                </section>
            </div>
            <aside>
                <h2>Ringkasan pesanan</h2>
                <dl>
                    <div><dt>Paket <?php echo esc_html($tier->label()); ?></dt><dd data-durasi><?php echo esc_html($chosen->duration()); ?></dd></div>
                    <div><dt>Harga</dt><dd data-harga-pilihan><?php echo esc_html(Plan::rupiah($chosen->due())); ?></dd></div>
                    <div><dt>Kode unik</dt><dd>Rp1 sampai Rp999</dd></div>
                    <div class="is-total"><dt>Total</dt><dd data-harga-pilihan><?php echo esc_html(Plan::rupiah($chosen->due())); ?></dd></div>
                </dl>
                <p><small>Belum termasuk kode unik. Angka kecil itu membantu kami mengenali pembayaranmu. Jumlah pastinya tampil setelah pesanan dibuat.</small></p>
                <?php if ($needsGuardian) : ?>
                    <label class="rl-setuju"><input type="checkbox" name="izin" value="1" required> <span>Orang tua atau waliku tahu dan mengizinkan pembelian ini.</span></label>
                <?php endif; ?>
                <button class="rl-btn">Buat pesanan</button>
                <p><small>
                    Tidak diperpanjang otomatis. Setelah masanya habis, akunmu kembali ke Gratis.
                    <?php if (Registration::termsUrl() !== '') : ?>
                        Dengan memesan, kamu menyetujui <a href="<?php echo esc_url(Registration::termsUrl()); ?>">Syarat Layanan</a>.
                    <?php endif; ?>
                </small></p>
            </aside>
        </form>
    <?php endif; ?>

    <?php if ($orders !== []) : ?>
        <section class="rl-pesan-riwayat">
            <h2>Pesananmu</h2>
            <ul class="rl-aktivitas">
                <?php foreach ($orders as $order) : ?>
                    <li>
                        <strong><a href="<?php echo esc_url(Checkout::orderUrl($order)); ?>"><?php echo esc_html(Entitlements::packageName($order)); ?></a></strong>
                        <span><?php echo esc_html(OrderStatus::from($order->status)->label() . ', ' . Plan::rupiah((int) $order->amount)); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
