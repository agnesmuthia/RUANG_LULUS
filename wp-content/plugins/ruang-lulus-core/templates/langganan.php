<?php

/**
 * Memilih paket, durasi, dan cara bayar, dengan ringkasan pesanan di sampingnya.
 *
 * @var array{tier: \RuangLulus\Core\Access\Tier, plans: list<\RuangLulus\Core\Plans\Plan>, exams: list<\RuangLulus\Core\Catalog\Category>, examId: int, methods: list<\RuangLulus\Core\Payments\PaymentMethod>, needsGuardian: bool, orders: list<object>, voucher: array{row: object|null, code: string, error: string}} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Payments\PaymentMethod;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Vouchers\Vouchers;

defined('ABSPATH') || exit;

['tier' => $tier, 'plans' => $plans, 'exams' => $exams, 'examId' => $examId, 'methods' => $methods, 'needsGuardian' => $needsGuardian, 'orders' => $orders, 'voucher' => $voucher] = $data;

$chosen = array_find($plans, static fn (Plan $plan): bool => (string) $plan->id === FormState::old('durasi')) ?? $plans[0] ?? null;
$monthly = array_find($plans, static fn (Plan $plan): bool => $plan->days === 30);
/** Penghematan nyata dibanding membayar bulanan selama 12 bulan. */
$saving = static fn (Plan $plan): int => $plan->days === 365 && $monthly !== null ? max(0, 12 * $monthly->due() - $plan->due()) : 0;
// Tanpa pilihan yang jelas, pembeli memilih sendiri supaya tidak membeli ujian yang salah.
$exam = count($exams) === 1 ? $exams[0] : array_find($exams, static fn (Category $exam): bool => $exam->id === $examId);
// Datang dari paket terkunci: ujiannya sudah diketahui, jadi tidak ditanyakan lagi.
$isFixed = $exam !== null && ! $tier->coversAllExams();
$cut = static fn (Plan $plan): int => $voucher['row'] === null ? 0 : Vouchers::discount($voucher['row'], $plan->due());
$isReady = $chosen !== null && $exams !== [] && $methods !== [];
$orders = array_filter($orders, static fn (object $order): bool => $order->status !== OrderStatus::Cancelled->value && ! OrderRepository::isExpired($order));
?>
<div class="rl-pesan-paket">
    <?php if (! PaymentSettings::isOpen()) : ?>
        <p class="rl-pesan">Mode uji: pembelian belum dibuka untuk umum. Halaman pemesanan ini hanya terlihat oleh pengelola dan akun penguji.</p>
    <?php endif; ?>
    <?php View::alert(); ?>

    <?php echo View::render('pilihan-paket', ['termId' => $examId]); ?>

    <nav class="rl-pilah" id="pesan" aria-label="Pilih paket">
        <?php foreach ([Tier::Premium, Tier::Pro] as $option) : ?>
            <a href="<?php echo esc_url(Checkout::url($option, $examId)); ?>"<?php echo $option === $tier ? ' aria-current="page"' : ''; ?>><?php echo esc_html($option->label()); ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (! $isReady) : ?>
        <p class="rl-pesan"><?php echo esc_html(match (true) {
            $exams === [] => 'Paket soal member belum terbit, jadi belum ada yang bisa dibeli.',
            $chosen === null => "Paket {$tier->label()} sedang tidak dijual.",
            default => 'Cara bayar belum diisi. Pengelola mengisinya di RUANG LULUS > Pembayaran.',
        }); ?></p>
    <?php else : ?>
        <form method="post" action="<?php echo esc_url(Checkout::url($tier, $examId)); ?>" data-rl-pesan>
            <?php View::action('pesan'); ?>
            <div class="rl-pesan-isi">
                <section>
                    <h2>Paket <?php echo esc_html($tier->label()); ?></h2>
                    <p><?php echo esc_html(match (true) {
                        $tier->coversAllExams() => 'Berlaku untuk semua ujian di Ruang Lulus.',
                        $isFixed => "Paket ini untuk {$exam->name}. Perlu semua ujian? Pilih Pro.",
                        default => 'Berlaku untuk satu ujian yang kamu pilih.',
                    }); ?></p>
                    <?php foreach (array_filter(ExamRepository::packetsByExam($tier), static fn (array $summary, string $name): bool => $summary['opened'] > 0 && (! $isFixed || $name === $exam->name), ARRAY_FILTER_USE_BOTH) as $name => $summary) : ?>
                        <p><?php echo esc_html("Untuk {$name}: {$summary['total']} paket. " . ($summary['opened'] === $summary['total']
                            ? 'Semuanya sudah terbuka.'
                            : 'Sekarang terbuka ' . ($summary['ready'] ?: "{$summary['opened']} paket") . ', sisanya masih ditulis dan dibuka bertahap.')); ?></p>
                    <?php endforeach; ?>
                    <?php if ($isFixed) : ?>
                        <input type="hidden" name="ujian" value="<?php echo esc_attr((string) $exam->id); ?>">
                    <?php elseif (! $tier->coversAllExams()) : ?>
                        <div class="rl-isian">
                            <label for="rl-ujian">Ujian</label>
                            <select name="ujian" id="rl-ujian" required>
                                <?php if ($exam === null) : ?>
                                    <option value="">Pilih ujianmu</option>
                                <?php endif; ?>
                                <?php foreach ($exams as $option) : ?>
                                    <option value="<?php echo esc_attr((string) $option->id); ?>"<?php selected($option === $exam); ?>><?php echo esc_html($option->name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <fieldset class="rl-pilihan-bayar">
                        <legend>Durasi</legend>
                        <?php foreach ($plans as $plan) : ?>
                            <label>
                                <input type="radio" name="durasi" value="<?php echo esc_attr((string) $plan->id); ?>" required<?php checked($plan === $chosen); ?>
                                    data-nama="<?php echo esc_attr($plan->duration()); ?>" data-harga="<?php echo esc_attr(Plan::rupiah($plan->due())); ?>"
                                    data-potongan="<?php echo esc_attr('-' . Plan::rupiah($cut($plan))); ?>" data-total="<?php echo esc_attr(Plan::rupiah($plan->due() - $cut($plan))); ?>">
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
                    <?php echo View::render('pilihan-cara-bayar', ['methods' => $methods]); ?>
                </section>
                <?php echo View::render('isian-voucher', ['voucher' => $voucher]); ?>
            </div>
            <aside>
                <h2>Ringkasan pesanan</h2>
                <dl>
                    <div><dt>Paket <?php echo esc_html($tier->label()); ?></dt><dd data-durasi><?php echo esc_html($chosen->duration()); ?></dd></div>
                    <div><dt>Untuk</dt><dd data-ujian><?php echo esc_html($tier->coversAllExams() ? 'Semua ujian' : $exam->name ?? 'Belum dipilih'); ?></dd></div>
                    <div><dt>Harga</dt><dd data-harga-pilihan><?php echo esc_html(Plan::rupiah($chosen->due())); ?></dd></div>
                    <?php if ($voucher['row'] !== null) : ?>
                        <div><dt>Voucher <?php echo esc_html($voucher['code']); ?></dt><dd data-potongan><?php echo esc_html('-' . Plan::rupiah($cut($chosen))); ?></dd></div>
                    <?php endif; ?>
                    <div data-unik<?php echo $methods[0] === PaymentMethod::Midtrans && in_array(FormState::old('cara'), ['', 'midtrans'], true) ? ' hidden' : ''; ?>><dt>Kode unik</dt><dd>Rp1 sampai Rp999</dd></div>
                    <div class="is-total"><dt>Total</dt><dd data-total><?php echo esc_html(Plan::rupiah($chosen->due() - $cut($chosen))); ?></dd></div>
                </dl>
                <p data-unik<?php echo $methods[0] === PaymentMethod::Midtrans && in_array(FormState::old('cara'), ['', 'midtrans'], true) ? ' hidden' : ''; ?>><small>Transfer dan QRIS manual ditambah kode unik, angka kecil yang membantu kami mengenali pembayaranmu. Jumlah pastinya tampil setelah pesanan dibuat.</small></p>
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
                        <strong><a href="<?php echo esc_url(Checkout::orderUrl($order)); ?>"><?php echo esc_html(OrderRepository::title($order)); ?></a></strong>
                        <span><?php echo esc_html(OrderStatus::from($order->status)->label() . ', ' . Plan::rupiah((int) $order->amount)); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
