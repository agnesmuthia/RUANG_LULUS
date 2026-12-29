<?php

/**
 * Paket soal SKB satu mata pelajaran atau jabatan, atau semuanya di halaman SKB.
 *
 * @var array{category: RuangLulus\Core\Catalog\Category, exams: list<object>, running: list<object>, userId: int} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;

defined('ABSPATH') || exit;

['category' => $category, 'exams' => $exams, 'running' => $running, 'userId' => $userId] = $data;
$loginUrl = add_query_arg('lanjut', "kategori-{$category->id}", Pages::url('masuk'));
$runningIds = array_column($running, 'id', 'exam_id');
$isList = count(array_unique(array_column($exams, 'term_id'))) > 1;
$isMember = MembershipAccess::can($userId, $category->id, Tier::Premium);
?>
<div class="rl-simulasi rl-paket-jabatan">
    <?php View::alert(); ?>
    <?php foreach ($running as $attempt) : ?>
        <div class="rl-lanjut">
            <p><strong><?php echo esc_html($attempt->title); ?></strong> belum selesai<?php echo $attempt->deadline_at !== null ? '. Waktunya tetap berjalan.' : '.'; ?></p>
            <a class="rl-btn" href="<?php echo esc_url(ExamForms::url('ujian', (int) $attempt->id)); ?>">Lanjutkan</a>
        </div>
    <?php endforeach; ?>
    <?php if (array_any($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Draft->value)) : ?>
        <p class="rl-pesan">Paket bertanda Draf hanya terlihat oleh tim. Terbitkan dari wp-admin, RUANG LULUS, Simulasi.</p>
    <?php endif; ?>
    <section class="rl-paket is-premium" aria-labelledby="rl-paket-skb">
        <header>
            <h2 id="rl-paket-skb"><?php echo esc_html($category->name === 'SKB' ? 'Paket soal SKB' : "Paket soal SKB {$category->name}"); ?></h2>
            <p><?php echo JobLessons::isTeacher($category) ? 'Kasus pedagogik dan materi mata pelajaran' : 'Materi pokok jabatan'; ?> dalam satu simulasi berwaktu, lengkap dengan pembahasan.</p>
            <p>Terbuka untuk Premium CPNS dan Pro.</p>
        </header>
        <?php if (! $isMember) : ?>
            <p class="rl-paket-tutup">
                <?php if (PaymentSettings::isOpen()) : ?>
                    <a class="rl-btn t" href="<?php echo esc_url(Checkout::url(Tier::Premium, $category->id)); ?>">Pilih Premium</a>
                <?php else : ?>
                    Pembelian belum dibuka.
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <ul>
            <?php foreach ($exams as $exam) : ?>
                <?php echo View::render('paket', compact('exam', 'userId', 'loginUrl') + ['isRunning' => isset($runningIds[$exam->id]), 'subject' => $isList ? Catalog::find((int) $exam->term_id)->name ?? '' : '']); ?>
            <?php endforeach; ?>
        </ul>
    </section>
</div>
