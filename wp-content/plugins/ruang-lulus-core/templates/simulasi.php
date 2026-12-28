<?php

/**
 * Paket simulasi dan latihan singkat. Dipakai halaman Simulasi dan setiap halaman ujian.
 *
 * @var array{exams: list<object>, practice: list<array<string, mixed>>, running: list<object>, userId: int, termId: int, quickTry: string, jobSubjects: list<RuangLulus\Core\Catalog\Category>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Ads\AdSettings;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

['exams' => $exams, 'practice' => $practice, 'running' => $running, 'userId' => $userId, 'termId' => $termId, 'quickTry' => $quickTry] = $data;

$loginUrl = add_query_arg('lanjut', $termId > 0 ? "kategori-{$termId}" : 'simulasi', Pages::url('masuk'));
$runningIds = array_column($running, 'id', 'exam_id');
// Urutan judul biasa menaruh Paket 10 sebelum Paket 2.
usort($exams, static fn (object $a, object $b): int => strnatcmp($a->title, $b->title));
$isTeam = Capability::ManageQuestions->allowed();
$packets = QuestionRepository::packets();
// Paket yang belum bisa dibuka siapa pun diringkas, supaya tidak terlihat seolah sudah bisa dikerjakan.
$isComing = static fn (object $exam): bool => $exam->status === ExamStatus::Draft->value
    && (! $isTeam || ($exam->packet !== '' && ! in_array($exam->packet, $packets, true)));
$count = static fn (Tier $tier): int => count(array_filter($exams, static fn (object $exam): bool => (int) $exam->min_tier > Tier::Free->value && (int) $exam->min_tier <= $tier->value));
// Halaman Simulasi memuat beberapa ujian sekaligus, jadi jumlah dan nomor paketnya disebut bersama nama ujiannya.
$examOf = static fn (object $exam): string => Catalog::examOf((int) $exam->term_id)->name ?? '';
$isMixed = $termId === 0 || count(array_unique(array_map($examOf, $exams))) > 1;
/** @return array<string, list<object>> Paket per jenis, misalnya PPPK Umum dan PPPK Guru. Tanpa nama bila jenisnya hanya satu. */
$isVaried = count(array_unique(array_map(ExamRepository::series(...), $exams))) > 1;
$bySeries = static function (array $items) use ($isVaried): array {
    $grouped = [];

    foreach ($items as $exam) {
        $grouped[$isVaried ? ExamRepository::series($exam) : ''][] = $exam;
    }

    return $grouped;
};
/** @return array<string, list<object>> Paket per nama ujian, atau satu kelompok tanpa nama bila ujiannya hanya satu. */
$byExam = static function (array $items) use ($examOf, $isMixed): array {
    $grouped = [];

    foreach ($items as $exam) {
        $grouped[$isMixed ? $examOf($exam) : ''][] = $exam;
    }

    return $grouped;
};
/** @return string Contoh: "30 paket soal", atau "1 paket CPNS dan 1 paket OSN SMA". */
$amount = static function (Tier $tier) use ($exams, $byExam): string {
    $included = $byExam(array_filter($exams, static fn (object $exam): bool => $tier === Tier::Free
        ? (int) $exam->min_tier === Tier::Free->value
        : (int) $exam->min_tier <= $tier->value));

    return ExamRepository::join(array_map(
        static fn (string $name, array $items): string => count($items) . ' paket ' . ($name ?: 'soal'),
        array_keys($included),
        $included,
    ));
};
$premiumTotal = $count(Tier::Premium);
$proTotal = $count(Tier::Pro);
$proOnly = $proTotal - $premiumTotal;
$freeTotal = count($exams) - $proTotal;
$lessonsOpen = (bool) Settings::get('lessons_open');
$groups = array_filter([
    [Tier::Free, 'Gratis', 'Cukup daftar, tanpa bayar.', array_filter([
        'Simulasi lengkap dengan batas waktu',
        'Bisa dikerjakan ' . Settings::get('free_weekly_simulations') . ' kali dalam 7 hari',
        Settings::get('free_full_explanations') ? 'Nilai, kunci, dan pembahasan setiap soal' : 'Nilai dan kunci setiap soal',
        $lessonsOpen ? (LessonAccess::memberFieldIds() === [] ? 'Semua materi terbuka penuh' : 'Semua materi terbuka penuh, kecuali SKB CPNS') : '',
    ])],
    [Tier::Premium, 'Premium', 'Untuk satu ujian yang kamu pilih.', array_filter([
        'Sudah termasuk paket gratis, dan soal di setiap paket berbeda',
        'Simulasi bisa diulang tanpa batas',
        $lessonsOpen ? '' : 'Semua materi ujian itu terbuka sampai selesai',
        'Pembahasan lengkap dan analisis materi terlemah',
        AdSettings::isOn() ? 'Bebas iklan' : '',
    ])],
    [Tier::Pro, 'Pro', 'Untuk yang ingin latihan paling banyak atau menyiapkan lebih dari satu ujian.', [
        $proOnly > 0 && $premiumTotal > 0 ? "Semua paket Premium, ditambah {$proOnly} paket khusus Pro" : 'Semua paket Premium',
        'Semua manfaat Premium',
        'Berlaku untuk semua ujian di Ruang Lulus',
    ]],
], static fn (array $group): bool => match ($group[0]) {
    Tier::Free => $freeTotal > 0,
    Tier::Premium => $premiumTotal > 0,
    Tier::Pro => $proTotal > 0,
});
?>
<div class="rl-simulasi">
    <?php View::alert(); ?>

    <?php foreach ($running as $attempt) : ?>
        <div class="rl-lanjut">
            <p><strong><?php echo esc_html($attempt->title); ?></strong> belum selesai<?php echo $attempt->deadline_at !== null ? '. Waktunya tetap berjalan.' : '.'; ?></p>
            <a class="rl-btn" href="<?php echo esc_url(ExamForms::url('ujian', (int) $attempt->id)); ?>">Lanjutkan</a>
        </div>
    <?php endforeach; ?>

    <?php if ($exams === [] && $practice === []) : ?>
        <div class="rl-siap">
            <h2>Soalnya sedang kami periksa</h2>
            <p>Setiap soal dibaca dan dicocokkan dengan sumbernya sebelum terbit. Daftar dan pilih target ujianmu, supaya simulasi pertamanya langsung muncul di dasbormu.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url($userId > 0 ? 'dasbor' : 'daftar')); ?>"><?php echo $userId > 0 ? 'Ke dasbor' : 'Daftar gratis'; ?></a>
        </div>
    <?php endif; ?>

    <?php if ($isTeam && array_any($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Draft->value)) : ?>
        <p class="rl-pesan">Paket bertanda Draf hanya terlihat oleh tim. Terbitkan dari wp-admin, RUANG LULUS, Simulasi.</p>
    <?php endif; ?>

    <?php echo $quickTry; ?>

    <?php if ($groups !== [] && $termId > 0) : ?>
        <header class="rl-pilih" id="pilih-paket">
            <h2>Pilih paketmu</h2>
            <p><?php echo esc_html($proTotal > 0
                ? 'Mulai dari paket Gratis yang lengkap dan berwaktu. Kalau butuh lebih banyak soal, lanjutkan dengan Premium atau Pro.'
                : 'Tekan paketnya untuk langsung memulai simulasi yang lengkap dan berwaktu.'); ?></p>
        </header>
    <?php endif; ?>

    <?php foreach ($groups as [$tier, $title, $text, $benefits]) : ?>
        <?php $key = strtolower($tier->name); ?>
        <?php $packages = array_filter($exams, static fn (object $exam): bool => (int) $exam->min_tier === $tier->value); ?>
        <?php $coming = array_values(array_filter($packages, $isComing)); ?>
        <?php $packages = array_udiff($packages, $coming, static fn (object $a, object $b): int => $a->id <=> $b->id); ?>
        <?php $prices = array_map(static fn (Plan $plan): string => Plan::rupiah($plan->due()) . ' ' . $plan->period(), $tier === Tier::Free ? [] : PlanRepository::shown($tier)); ?>
        <section class="rl-paket is-<?php echo esc_attr($key); ?>" aria-labelledby="rl-paket-<?php echo esc_attr($key); ?>">
            <header>
                <h2 id="rl-paket-<?php echo esc_attr($key); ?>"><?php echo esc_html($title); ?></h2>
                <p class="rl-paket-jumlah"><strong><?php echo esc_html($amount($tier)); ?></strong> <span><?php echo esc_html(implode(' atau ', $prices)); ?></span></p>
                <p><?php echo esc_html($text); ?></p>
                <ul class="rl-paket-manfaat">
                    <?php foreach ($benefits as $benefit) : ?>
                        <li><?php echo esc_html($benefit); ?></li>
                    <?php endforeach; ?>
                </ul>
            </header>
            <?php if ($tier !== Tier::Free && array_any($packages, static fn (object $exam): bool => ! MembershipAccess::tierFor($userId, (int) $exam->term_id)->covers($tier))) : ?>
                <?php if (PaymentSettings::isOpen()) : ?>
                    <p class="rl-paket-tutup"><a class="rl-btn t" href="<?php echo esc_url(Checkout::url($tier, $termId)); ?>">Pilih <?php echo esc_html($tier->label()); ?></a></p>
                <?php else : ?>
                    <p class="rl-paket-tutup">Pembelian belum dibuka. Sambil menunggu, kerjakan paket gratisnya dulu.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php foreach ($bySeries($packages) as $name => $items) : ?>
                <?php if ($name !== '') : ?>
                    <h3 class="rl-paket-jenis"><?php echo esc_html($name); ?></h3>
                <?php endif; ?>
                <ul>
                    <?php foreach ($items as $exam) : ?>
                        <?php echo View::render('paket', compact('exam', 'userId', 'loginUrl') + ['isRunning' => isset($runningIds[$exam->id])]); ?>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
            <?php foreach ($byExam($coming) as $name => $items) : ?>
                <?php $kinds = $bySeries($items); ?>
                <?php $ranges = array_map(static fn (string $kind, array $list): string => trim("{$kind} " . (ExamRepository::packageRange($list) ?: count($list) . ' paket')), array_keys($kinds), $kinds); ?>
                <div class="rl-paket-nanti">
                    <h3><?php echo esc_html((count($kinds) === 1 ? $ranges[0] : trim(count($items) . " paket {$name}")) . ' segera hadir'); ?></h3>
                    <p><?php echo esc_html((count($kinds) === 1 ? '' : implode('; ', $ranges) . '. ') . 'Soalnya sedang ditulis dan diperiksa, lalu dibuka satu per satu.'); ?></p>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endforeach; ?>

    <?php if ($data['jobSubjects'] !== []) : ?>
        <section class="rl-cepat" id="paket-skb">
            <h2>Paket soal SKB</h2>
            <p class="rl-lead">Pilih mata pelajaran guru atau jabatanmu. Terbuka untuk Premium CPNS dan Pro.</p>
            <ul>
                <?php foreach ($data['jobSubjects'] as $subject) : ?>
                    <li><a class="rl-btn garis" href="<?php echo esc_url("{$subject->url}#paket"); ?>"><?php echo esc_html($subject->name); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php // Latihan per subtes tidak ditawarkan di halaman yang sudah punya simulasi utuh. ?>
    <?php if ($practice !== [] && $quickTry === '') : ?>
        <section class="rl-cepat" id="latihan">
            <h2>Latihan singkat</h2>
            <p class="rl-lead">Sepuluh soal sekali jalan. Pembahasannya langsung terbuka setelah kamu menjawab.</p>
            <ul>
                <?php foreach ($practice as ['category' => $category, 'exam' => $exam]) : ?>
                    <?php $left = $userId > 0 ? FreePlan::practiceLeft($userId, MembershipAccess::tierFor($userId, $category->id)) : null; ?>
                    <li>
                        <?php if ($userId === 0) : ?>
                            <a class="rl-btn garis" href="<?php echo esc_url($loginUrl); ?>"><?php echo esc_html("Masuk untuk latihan {$category->name}"); ?></a>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                                <?php View::action('mulai_latihan'); ?>
                                <input type="hidden" name="materi" value="<?php echo esc_attr((string) $category->id); ?>">
                                <button class="rl-btn garis"<?php disabled($left, 0); ?>><?php echo esc_html("Latihan {$category->name}" . ($termId === 0 && $exam ? " {$exam->name}" : '')); ?></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (isset($left)) : ?>
                <p class="rl-catatan"><?php echo esc_html($left === 0 ? 'Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.' : "Sisa kuota gratis hari ini: {$left} soal."); ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <p class="rl-catatan">Belum menemukan tipe soal yang kamu cari? <a href="<?php echo esc_url(add_query_arg('perihal', 'soal', Pages::url('kontak'))); ?>">Minta contohnya</a>.</p>
</div>
