<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Front\LearningPages;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

[
    'exams' => $exams, 'exam' => $exam, 'questions' => $questions, 'revealed' => $revealed, 'total' => $total,
    'page' => $page, 'pages' => $pages, 'isFull' => $isFull, 'isPremium' => $isPremium,
] = $data;
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'soal-tersimpan']); ?>
    <?php View::alert(); ?>

    <?php if ($questions === []) : ?>
        <div class="rl-siap">
            <h2>Belum ada soal yang kamu simpan</h2>
            <p>Tekan <strong>Simpan soal</strong> saat mengerjakan latihan atau membaca pembahasan. Soalnya menunggu di sini untuk kamu pelajari lagi.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url('hasil')); ?>">Buka riwayat</a>
        </div>
    <?php else : ?>
        <?php echo View::render('pilih-ujian', compact('exams', 'exam') + ['page' => 'soal-tersimpan']); ?>
        <div class="rl-tersimpan-kepala">
            <p><?php echo esc_html($isPremium ? "{$total} soal tersimpan." : "{$total} dari " . Settings::get('free_bookmarks') . ' soal tersimpan. Premium menyimpan tanpa batas.'); ?></p>
            <form method="post">
                <?php View::action('ulangi_tersimpan'); ?>
                <input type="hidden" name="kategori" value="<?php echo esc_attr((string) $exam->id); ?>">
                <button class="rl-btn">Kerjakan ulang</button>
            </form>
        </div>
        <div>
            <?php foreach ($questions as $index => $question) : ?>
                <?php $subtest = Catalog::subtestOf((int) $question->term_id); ?>
                <details class="rl-bahas">
                    <summary>
                        <b><?php echo esc_html((string) (($page - 1) * Bookmarks::PER_PAGE + $index + 1)); ?></b>
                        <span><?php echo esc_html(QuestionHtml::excerpt($question->body, 14)); ?></span>
                        <em><?php echo esc_html($subtest->name ?? ''); ?></em>
                    </summary>
                    <?php echo View::render('pembahasan-soal', [
                        'question' => $question,
                        // Di sini tidak ada jawaban siswa, hanya soal dan kuncinya.
                        'feedback' => AttemptApi::feedback($question, (object) ['option_id' => null, 'response' => null]),
                        'chosen' => null,
                        'isFull' => $isFull,
                        'isOpen' => in_array((int) $question->id, $revealed, true),
                        'isSaved' => true,
                        'sectionId' => $subtest->id ?? $exam->id,
                        'sectionName' => $subtest->name ?? $exam->name,
                    ]); ?>
                </details>
            <?php endforeach; ?>
        </div>
        <?php if ($pages > 1) : ?>
            <nav class="rl-pilah" aria-label="Halaman soal tersimpan">
                <?php for ($number = 1; $number <= $pages; ++$number) : ?>
                    <a href="<?php echo esc_url(add_query_arg('hal', $number, LearningPages::url('soal-tersimpan', $exam))); ?>"<?php echo $number === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html((string) $number); ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
