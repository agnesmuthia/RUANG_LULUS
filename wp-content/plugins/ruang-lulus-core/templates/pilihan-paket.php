<?php

/** Perbandingan Gratis, Premium, dan Pro. Harga dan batasnya mengikuti wp-admin, dan isi yang belum terbit ditandai. */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

$packets = array_column(ExamRepository::open(), null, 'packet');
$civilPremium = array_filter(range(2, 6), static fn (int $number): bool => isset($packets["cpns-0{$number}"]));
$hasOlympiad = array_any($packets, static fn (object $exam): bool => (int) $exam->free_questions > 0);
$hasLessons = Lessons::exist();
$showsExplanations = (bool) Settings::get('free_full_explanations');

// Tiap baris: manfaat, dan apakah sudah bisa dipakai sekarang.
$plans = [
    [Tier::Free, 'Gratis', 'Untuk mencoba dan mengukur kemampuan awal.', [
        ['Paket 1 CPNS lengkap', isset($packets['cpns-01'])],
        ['Separuh pertama paket OSN', $hasOlympiad],
        ['Bagian awal setiap materi', $hasLessons],
        ['Latihan ' . Settings::get('free_daily_questions') . ' soal per hari', true],
        ['Simulasi ' . Settings::get('free_weekly_simulations') . ' kali per 7 hari', true],
        [$showsExplanations ? 'Kunci dan pembahasan' : 'Kunci dan skor', true],
    ]],
    [Tier::Premium, 'Premium', 'Untuk fokus pada satu ujian yang kamu pilih.', [
        ['Semua paket soal ujian pilihanmu, misalnya CPNS Paket 2 sampai 6', count($civilPremium) === 5],
        ['Paket OSN utuh sampai soal terakhir', $hasOlympiad],
        ['Semua materi ujian itu sampai selesai', $hasLessons],
        ['Latihan tanpa batas harian di semua tingkat kesulitan', true],
        ['Simulasi bisa diulang tanpa batas mingguan', true],
        ['Pembahasan lengkap dan analisis materi terlemah', true],
    ]],
    [Tier::Pro, 'Pro', 'Untuk kamu yang menyiapkan lebih dari satu ujian.', [
        ['Semua manfaat Premium', true],
        ['Berlaku untuk semua ujian, dari CPNS sampai OSN', true],
        ['Jalur belajar pribadi', false],
        ['Tryout khusus Pro', false],
        ['Laporan belajar berkala', false],
    ]],
];
?>
<section class="rl-banding" aria-labelledby="rl-banding">
    <h2 id="rl-banding">Pilih cara belajarmu</h2>
    <p class="rl-lead">Mulai dari yang gratis. Berlangganan kalau kamu butuh soal dan materi lebih banyak.</p>
    <div>
        <?php foreach ($plans as [$tier, $name, $text, $benefits]) : ?>
            <article class="is-<?php echo esc_attr(strtolower($tier->name)); ?>">
                <h3><?php echo esc_html($name); ?></h3>
                <p><?php echo esc_html($text); ?></p>
                <?php if ($tier === Tier::Free) : ?>
                    <p class="rl-banding-harga"><strong>Rp0</strong> <span>selamanya</span></p>
                <?php endif; ?>
                <?php foreach ($tier === Tier::Free ? [] : PlanRepository::shown($tier) as $plan) : ?>
                    <p class="rl-banding-harga">
                        <?php if ($plan->salePrice !== null) : ?>
                            <s><span class="rl-sr">Harga biasa </span><?php echo esc_html(Plan::rupiah($plan->price)); ?></s>
                        <?php endif; ?>
                        <strong><?php echo esc_html(Plan::rupiah($plan->due())); ?></strong>
                        <span><?php echo esc_html($plan->period()); ?></span>
                    </p>
                <?php endforeach; ?>
                <ul>
                    <?php foreach ($benefits as [$benefit, $isReady]) : ?>
                        <li<?php echo $isReady ? '' : ' class="is-nanti"'; ?>><?php echo esc_html($benefit); ?><?php echo $isReady ? '' : ' <small>Segera hadir</small>'; ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($tier !== Tier::Free) : ?>
                    <p class="rl-banding-tutup">Pembelian belum dibuka</p>
                <?php elseif (is_user_logged_in()) : ?>
                    <a class="rl-btn n" href="<?php echo esc_url(Pages::url('simulasi')); ?>">Mulai berlatih</a>
                <?php else : ?>
                    <a class="rl-btn n" href="<?php echo esc_url(Pages::url('daftar')); ?>">Daftar gratis</a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
