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
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Vouchers\Vouchers;

defined('ABSPATH') || exit;

['tier' => $tier, 'plans' => $plans, 'exams' => $exams, 'examId' => $examId, 'methods' => $methods, 'needsGuardian' => $needsGuardian, 'orders' => $orders, 'voucher' => $voucher] = $data;

// Lamanya tidak dipilihkan: pembeli menekan sendiri 1 bulan atau 12 bulan.
$chosen = array_find($plans, static fn (Plan $plan): bool => (string) $plan->id === FormState::old('durasi')) ?? (count($plans) === 1 ? $plans[0] : null);
$monthly = array_find($plans, static fn (Plan $plan): bool => $plan->days === 30);
/** Penghematan nyata dibanding membayar bulanan selama 12 bulan. */
$saving = static fn (Plan $plan): int => $plan->days === 365 && $monthly !== null ? max(0, 12 * $monthly->due() - $plan->due()) : 0;
// Tanpa pilihan yang jelas, pembeli memilih sendiri supaya tidak membeli ujian yang salah.
$exam = count($exams) === 1 ? $exams[0] : array_find($exams, static fn (Category $exam): bool => $exam->id === $examId);
// Datang dari paket terkunci: ujiannya sudah diketahui, jadi tidak ditanyakan lagi.
$isFixed = $exam !== null && ! $tier->coversAllExams();
$cut = static fn (Plan $plan): int => $voucher['row'] === null ? 0 : Vouchers::discount($voucher['row'], $plan->due());
$isReady = $plans !== [] && $exams !== [] && $methods !== [];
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
            $plans === [] => "Paket {$tier->label()} sedang tidak dijual.",
            default => 'Pembayaran otomatis belum diisi. Pengelola mengisinya di RUANG LULUS > Pembayaran.',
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
                    <style>
                        .rl-durasi label::after { content: "Pilih \203A"; flex: none; padding: 6px 12px; border-radius: 99px; background: var(--rl-ungu); color: #fff; font-weight: 700; font-size: 14px; white-space: nowrap; }
                        .rl-durasi label:has(:checked)::after { content: "\2713 Dipilih"; }
                        .rl-durasi label strong, .rl-durasi em { white-space: nowrap; }
                        @media (max-width: 520px) { .rl-durasi label { flex-wrap: wrap; } .rl-durasi label::after { flex-basis: 100%; box-sizing: border-box; text-align: center; } }
                        .rl-durasi p.rl-durasi-ingat { margin: 0 0 10px; padding: 12px 16px; border-radius: var(--rl-r-kontrol); background: var(--rl-toska); color: var(--rl-navy); font-weight: 700; }
                    </style>
                    <fieldset class="rl-pilihan-bayar rl-durasi">
                        <legend style="white-space:nowrap">Durasi</legend>
                        <?php if (count($plans) > 1) : ?>
                            <p class="rl-durasi-ingat" id="rl-durasi-ingat">&#128071; Pilih dulu: mau <?php echo esc_html(implode(' atau ', array_map(static fn (Plan $plan): string => $plan->duration(), $plans))); ?>? Tekan salah satu di bawah ini.</p>
                        <?php endif; ?>
                        <?php foreach ($plans as $plan) : ?>
                            <label>
                                <input type="radio" name="durasi" value="<?php echo esc_attr((string) $plan->id); ?>" required<?php checked($plan === $chosen); ?>
                                    aria-describedby="rl-durasi-ingat" data-nama="<?php echo esc_attr($plan->duration()); ?>" data-harga="<?php echo esc_attr(Plan::rupiah($plan->due())); ?>"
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
                    <div><dt>Paket <?php echo esc_html($tier->label()); ?></dt><dd data-durasi><?php echo esc_html($chosen?->duration() ?? 'Belum dipilih'); ?></dd></div>
                    <div><dt>Untuk</dt><dd data-ujian><?php echo esc_html($tier->coversAllExams() ? 'Semua ujian' : $exam->name ?? 'Belum dipilih'); ?></dd></div>
                    <div><dt>Harga</dt><dd data-harga-pilihan><?php echo esc_html($chosen === null ? '-' : Plan::rupiah($chosen->due())); ?></dd></div>
                    <?php if ($voucher['row'] !== null) : ?>
                        <div><dt>Voucher <?php echo esc_html($voucher['code']); ?></dt><dd data-potongan><?php echo esc_html($chosen === null ? '-' : '-' . Plan::rupiah($cut($chosen))); ?></dd></div>
                    <?php endif; ?>
                    <div class="is-total"><dt>Total</dt><dd data-total><?php echo esc_html($chosen === null ? '-' : Plan::rupiah($chosen->due() - $cut($chosen))); ?></dd></div>
                </dl>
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
