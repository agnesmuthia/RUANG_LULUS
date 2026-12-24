<?php

/**
 * Lembar soal. Kunci dan skor simulasi tidak pernah dicetak di halaman ini.
 *
 * @var array<string, mixed> $data
 */

declare(strict_types=1);

use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;

defined('ABSPATH') || exit;

['attempt' => $attempt, 'items' => $items] = $data;

$isPractice = $attempt->exam_id === null;
$sections = array_column($attempt->snapshot['sections'], 'name', 'term_id');
$seconds = AttemptService::secondsLeft($attempt);
$lastSection = 0;
?>
<form class="rl-ujian" method="post" action="<?php echo esc_url(ExamForms::url('hasil', (int) $attempt->id)); ?>" data-rl-ujian>
    <?php View::action('selesai'); ?>
    <input type="hidden" name="sesi" value="<?php echo esc_attr($attempt->id); ?>">

    <header class="rl-ujian-bar">
        <div>
            <h1><?php echo esc_html($attempt->snapshot['title']); ?></h1>
            <p data-subtes><?php echo esc_html($isPractice ? count($items) . ' soal' : (string) reset($sections)); ?></p>
        </div>
        <?php if ($seconds !== null) : ?>
            <div class="rl-ujian-waktu" role="timer" aria-label="Sisa waktu" data-waktu><?php echo esc_html(sprintf('%02d.%02d', intdiv($seconds, 60), $seconds % 60)); ?></div>
        <?php else : ?>
            <a href="<?php echo esc_url(Pages::url('simulasi')); ?>">Keluar</a>
        <?php endif; ?>
    </header>
    <p class="rl-ujian-kabar" role="status" data-kabar hidden></p>

    <div class="rl-ujian-isi">
        <div class="rl-ujian-lembar">
            <?php View::alert(); ?>
            <noscript><p class="rl-pesan"><?php echo $isPractice ? 'Latihan membutuhkan JavaScript. Nyalakan dulu di browsermu.' : 'JavaScript mati, jadi jawaban baru tersimpan saat kamu menekan Kumpulkan. Perhatikan waktunya.'; ?></p></noscript>
            <?php foreach ($items as $index => ['answer' => $answer, 'question' => $question]) : ?>
                <?php $id = (int) $question->id; ?>
                <fieldset class="rl-ujian-soal" id="soal-<?php echo esc_attr((string) $id); ?>" tabindex="-1"
                    data-soal="<?php echo esc_attr((string) $id); ?>"
                    data-subtes-soal="<?php echo esc_attr($sections[(int) $answer->section_term_id] ?? ''); ?>">
                    <legend>Soal <?php echo esc_html((string) ($index + 1)); ?> <span>dari <?php echo esc_html((string) count($items)); ?></span></legend>
                    <div class="rl-ujian-tanya"><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
                    <?php echo QuestionImages::tag($question->image_id, 'Gambar untuk soal ' . ($index + 1), 'rl-ujian-gambar'); ?>
                    <div class="rl-ujian-opsi<?php echo array_all($question->options, static fn (object $option): bool => $option->image_id !== null) ? ' is-gambar' : ''; ?>">
                        <?php foreach ($question->options as $position => $option) : ?>
                            <label data-opsi="<?php echo esc_attr($option->id); ?>">
                                <input type="radio" name="jawaban[<?php echo esc_attr((string) $id); ?>]" value="<?php echo esc_attr($option->id); ?>"
                                    <?php checked($answer->option_id, $option->id); ?><?php disabled($isPractice && $answer->option_id !== null); ?>>
                                <b aria-hidden="true"><?php echo esc_html(chr(65 + $position)); ?></b>
                                <span><?php echo wp_kses_post(QuestionHtml::display($option->body)); ?><?php echo QuestionImages::tag($option->image_id, 'Pilihan ' . chr(65 + $position)); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($isPractice) : ?>
                        <button type="button" class="rl-btn" data-periksa<?php echo $answer->option_id !== null ? ' hidden' : ' disabled'; ?>>Periksa jawaban</button>
                        <div class="rl-ujian-bahas" data-bahas aria-live="polite"
                            <?php if ($answer->option_id !== null) : ?>data-hasil="<?php echo esc_attr((string) wp_json_encode(AttemptApi::feedback($question, (int) $answer->option_id))); ?>"<?php endif; ?>></div>
                    <?php else : ?>
                        <label class="rl-ujian-ragu">
                            <input type="checkbox" name="ragu[<?php echo esc_attr((string) $id); ?>]" value="1"<?php checked($answer->is_doubtful, '1'); ?>> Masih ragu-ragu
                        </label>
                    <?php endif; ?>
                </fieldset>
            <?php endforeach; ?>
            <div class="rl-ujian-langkah">
                <button type="button" class="rl-btn garis" data-mundur>Sebelumnya</button>
                <button type="button" class="rl-btn garis rl-ujian-buka" data-panel aria-expanded="false" aria-controls="rl-nomor">Nomor soal</button>
                <button type="button" class="rl-btn" data-maju>Berikutnya</button>
            </div>
        </div>

        <aside class="rl-ujian-panel" id="rl-nomor" aria-label="Nomor soal">
            <?php foreach ($items as $index => ['answer' => $answer, 'question' => $question]) : ?>
                <?php
                $sectionId = (int) $answer->section_term_id;

                if ($sectionId !== $lastSection) {
                    echo $lastSection !== 0 ? '</div>' : '';
                    printf('<h2>%s</h2><div class="rl-ujian-nomor">', esc_html($sections[$sectionId] ?? 'Soal'));
                    $lastSection = $sectionId;
                }
                ?>
                <a href="#soal-<?php echo esc_attr($question->id); ?>" data-ke="<?php echo esc_attr($question->id); ?>"
                    class="<?php echo $answer->option_id !== null ? 'is-dijawab' : ''; ?><?php echo $answer->is_doubtful ? ' is-ragu' : ''; ?>"><?php echo esc_html((string) ($index + 1)); ?></a>
            <?php endforeach; ?>
            <?php echo $items !== [] ? '</div>' : ''; ?>
            <?php if (! $isPractice) : ?>
                <ul class="rl-ujian-arti">
                    <li><i class="is-dijawab"></i>Dijawab</li>
                    <li><i class="is-ragu"></i>Ragu-ragu</li>
                    <li><i></i>Belum</li>
                </ul>
            <?php endif; ?>
            <button class="rl-btn n" data-kumpulkan><?php echo $isPractice ? 'Selesai dan lihat hasil' : 'Kumpulkan'; ?></button>
        </aside>
    </div>

    <dialog class="rl-ujian-dialog" aria-labelledby="rl-dialog-judul">
        <h2 id="rl-dialog-judul">Kumpulkan sekarang?</h2>
        <p data-ringkas></p>
        <div>
            <button type="button" class="rl-btn garis" data-batal>Kembali mengerjakan</button>
            <button type="button" class="rl-btn" data-yakin>Ya, kumpulkan</button>
        </div>
    </dialog>
</form>
