<?php

/**
 * Paket simulasi dan latihan singkat. Dipakai halaman Simulasi dan setiap halaman ujian.
 *
 * @var array{exams: list<object>, practice: list<array<string, mixed>>, running: list<object>, userId: int, termId: int} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

['exams' => $exams, 'practice' => $practice, 'running' => $running, 'userId' => $userId, 'termId' => $termId] = $data;

$loginUrl = add_query_arg('lanjut', $termId > 0 ? "kategori-{$termId}" : 'simulasi', Pages::url('masuk'));
$runningIds = array_column($running, 'id', 'exam_id');
$groups = [
    'gratis' => ['Gratis', 'Coba dulu, tanpa bayar.', array_filter($exams, static fn (object $exam): bool => (int) $exam->min_tier === Tier::Free->value)],
    'member' => ['Member', 'Paket tambahan dengan soal yang berbeda di setiap paket.', array_filter($exams, static fn (object $exam): bool => (int) $exam->min_tier > Tier::Free->value)],
];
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

    <?php if (Capability::ManageQuestions->allowed() && array_any($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Draft->value)) : ?>
        <p class="rl-pesan">Paket bertanda Draf hanya terlihat oleh tim. Terbitkan dari wp-admin, RUANG LULUS, Simulasi.</p>
    <?php endif; ?>

    <?php foreach ($groups as $key => [$title, $text, $packages]) : ?>
        <?php if ($packages !== []) : ?>
            <section class="rl-paket is-<?php echo esc_attr($key); ?>" aria-labelledby="rl-paket-<?php echo esc_attr($key); ?>">
                <header>
                    <h2 id="rl-paket-<?php echo esc_attr($key); ?>"><?php echo esc_html($title); ?></h2>
                    <p><?php echo esc_html($text); ?></p>
                </header>
                <ul>
                    <?php foreach ($packages as $exam) : ?>
                        <?php echo View::render('paket', compact('exam', 'userId', 'loginUrl') + ['isRunning' => isset($runningIds[$exam->id])]); ?>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php if ($practice !== []) : ?>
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
