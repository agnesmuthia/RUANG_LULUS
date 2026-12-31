<?php

/** Perbandingan Gratis, Premium, dan Pro. Harga dan batasnya mengikuti wp-admin, dan isi yang belum terbit ditandai. */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Ads\AdSettings;
use RuangLulus\Core\Assistant\AssistantSettings;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

// Di halaman langganan, ujian yang tadi dilihat tetap terpilih.
$termId = (int) ($data['termId'] ?? 0);
$packets = array_column(ExamRepository::open(), null, 'packet');
/** @return list<array{string, bool}> Jumlah paket setiap ujian, dan yang sudah terbuka. */
$amounts = static function (Tier $tier): array {
    $lines = [];

    foreach (ExamRepository::packetsByExam($tier) as $name => ['total' => $total, 'opened' => $opened, 'ready' => $ready, 'coming' => $coming]) {
        // Paket OSN dijelaskan di baris sendiri karena separuhnya gratis.
        $lines = str_starts_with($name, 'OSN') ? $lines : [...$lines, ...match (true) {
            $tier === Tier::Free && $total === 1 && $opened === 1 => [["1 paket {$name} lengkap", true]],
            $opened === 0 => [["{$total} paket {$name}", false]],
            $opened === $total => [["{$total} paket {$name}" . ($ready === '' ? '' : ": {$ready}"), true]],
            $ready === '' => [["{$total} paket {$name}, sekarang terbuka {$opened}", true]],
            default => [["{$total} paket {$name}, sekarang terbuka {$ready}", true], ["{$name} {$coming}", false]],
        }];
    }

    return $lines;
};
$hasOlympiad = array_any($packets, static fn (object $exam): bool => (int) $exam->free_questions > 0);
// Tryout Pro disebut tersedia hanya bila jadwalnya memang ada.
$hasProTryout = array_any($packets, static fn (object $exam): bool => (int) $exam->min_tier === Tier::Pro->value && $exam->starts_at !== null);
$hasLessons = Lessons::exist();
$lessonsOpen = (bool) Settings::get('lessons_open');
$memberFields = LessonAccess::memberFieldIds();
$memberField = Catalog::find($memberFields[0] ?? 0);
$hasMemberLessons = $memberField !== null && Lessons::exist($memberField);
// Mata pelajaran guru dan jabatan lain disebut terpisah, dan hanya yang sudah terbit.
$subjects = JobExams::subjects();
$teacherSubjects = array_column(array_filter($subjects, JobLessons::isTeacher(...)), 'name');
$otherSubjects = array_column(array_filter($subjects, static fn (Category $subject): bool => ! JobLessons::isTeacher($subject)), 'name');
$otherLessons = array_column(JobLessons::otherJobs(), 'name');
$ebookBenefit = static fn (Tier $tier): array => Pricing::percentFor($tier) > 0 && EbookRepository::published(1) !== [] ? [['Diskon e-book ' . Pricing::percentFor($tier) . '%', true]] : [];
$showsExplanations = (bool) Settings::get('free_full_explanations');

// Tiap baris: manfaat, dan apakah sudah bisa dipakai sekarang.
$plans = [
    [Tier::Free, 'Gratis', 'Untuk mencoba dan mengukur kemampuan awal.', [
        ...$amounts(Tier::Free),
        ['Separuh pertama paket OSN', $hasOlympiad],
        [$lessonsOpen ? ($memberFields === [] ? 'Semua materi, terbuka penuh' : 'Semua materi terbuka penuh, kecuali SKB CPNS') : 'Bagian awal setiap materi', $hasLessons],
        ['Latihan ' . Settings::get('free_daily_questions') . ' soal per hari', true],
        ['Simulasi ' . Settings::get('free_weekly_simulations') . ' kali per 7 hari', true],
        ...(Settings::get('free_bookmarks') > 0 ? [['Simpan ' . Settings::get('free_bookmarks') . ' soal untuk dipelajari lagi', true]] : []),
        [$showsExplanations ? 'Kunci dan pembahasan' : 'Kunci dan skor', true],
    ]],
    [Tier::Premium, 'Premium', 'Untuk fokus pada satu ujian yang kamu pilih.', [
        ...$amounts(Tier::Premium),
        ['Paket OSN utuh sampai soal terakhir', $hasOlympiad],
        ...($lessonsOpen ? [] : [['Semua materi ujian itu sampai selesai', $hasLessons]]),
        ...($memberFields === [] ? [] : [['Materi SKB guru bila memilih CPNS: ' . JobLessons::teacherSummary(), $hasMemberLessons]]),
        ...($memberFields === [] || $otherLessons === [] ? [] : [['Materi SKB ' . JobLessons::jobSummary($otherLessons) . ' bila memilih CPNS', true]]),
        ['Latihan tanpa batas harian di semua tingkat kesulitan', true],
        ...($teacherSubjects === [] ? [] : [['Paket soal SKB guru: ' . ExamRepository::join($teacherSubjects), true]]),
        ...($otherSubjects === [] ? [] : [['Paket soal SKB ' . JobLessons::jobSummary($otherSubjects), true]]),
        ['Simulasi bisa diulang tanpa batas mingguan', true],
        ['Pembahasan lengkap dan penguasaan setiap materi', true],
        ['Latihan ulang khusus soal yang belum tepat', true],
        ['Simpan soal tanpa batas', true],
        ...$ebookBenefit(Tier::Premium),
        ...(AdSettings::isOn() ? [['Bebas iklan', true]] : []),
    ]],
    [Tier::Pro, 'Pro', 'Untuk kamu yang menyiapkan lebih dari satu ujian.', [
        ['Semua manfaat Premium', true],
        ...$amounts(Tier::Pro),
        ...$ebookBenefit(Tier::Pro),
        ['Berlaku untuk semua ujian, dari CPNS sampai OSN', true],
        ['Jalur belajar pribadi dari tes awal sampai evaluasi', true],
        ['Laporan belajar setiap pekan', true],
        ['Tantangan mingguan soal tingkat atas dan papan peringkat Pro', true],
        ...(AssistantSettings::isOn() ? [['Asisten belajar AI, paling banyak ' . AssistantSettings::all()['daily'] . ' pertanyaan per hari' . (AssistantSettings::all()['min_age'] > Settings::get('min_age') ? ', untuk usia ' . AssistantSettings::all()['min_age'] . ' tahun ke atas' : ''), true]] : []),
        ['Tryout terjadwal khusus Pro', $hasProTryout],
    ]],
];
?>
<section class="rl-banding" aria-labelledby="rl-banding">
    <h2 id="rl-banding">Pilih cara belajarmu</h2>
    <p class="rl-lead">Mulai dari yang gratis. Berlangganan kalau kamu butuh lebih banyak paket soal.</p>
    <div>
        <?php foreach ($plans as [$tier, $name, $text, $benefits]) : ?>
            <article class="is-<?php echo esc_attr(strtolower($tier->name)); ?>">
                <h3><?php echo esc_html($name); ?></h3>
                <p><?php echo esc_html($text); ?></p>
                <?php if ($tier === Tier::Free) : ?>
                    <p class="rl-banding-harga"><strong>Rp0</strong> <span>selamanya</span></p>
                <?php endif; ?>
                <?php foreach ($tier === Tier::Free ? [] : PlanRepository::headline($tier) as $plan) : ?>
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
                <?php if ($tier !== Tier::Free && PaymentSettings::canOrder()) : ?>
                    <a class="rl-btn<?php echo $tier === Tier::Premium ? ' t' : ''; ?>" href="<?php echo esc_url(Checkout::url($tier, $termId) . '#pesan'); ?>">Pilih <?php echo esc_html($name); ?></a>
                <?php elseif ($tier !== Tier::Free) : ?>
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
