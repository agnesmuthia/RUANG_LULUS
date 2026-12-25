<?php

/**
 * Isi satu soal beserta kunci dan pembahasannya. Dipakai halaman hasil dan soal tersimpan.
 * Bila isOpen bernilai false, kunci dan pembahasannya sama sekali tidak dicetak.
 *
 * @var array{question: object, feedback: array<string, mixed>, chosen: int|null, isFull: bool, isOpen: bool, isSaved: bool, sectionId: int, sectionName: string} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Assistant\Assistant;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Questions\Material;
use RuangLulus\Core\Questions\QuestionAudio;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionType;

defined('ABSPATH') || exit;

[
    'question' => $question, 'feedback' => $feedback, 'chosen' => $chosen, 'isFull' => $isFull,
    'isOpen' => $isOpen, 'isSaved' => $isSaved, 'sectionId' => $sectionId, 'sectionName' => $sectionName,
] = $data;
$type = QuestionType::from($question->type);
$marks = (array) $feedback['tanda'];
?>
<div class="rl-bahas-isi">
    <p class="rl-materi-soal"><?php echo Material::html($question, $sectionId, $sectionName); ?></p>
    <?php if ($question->origin !== '') : ?>
        <p class="rl-asal"><?php echo esc_html($question->origin); ?></p>
    <?php endif; ?>
    <div><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
    <?php echo QuestionImages::tag($question->image_id, 'Gambar soal', 'rl-ujian-gambar'); ?>
    <?php echo QuestionAudio::tag($question->audio_id ?? null, 'Rekaman soal'); ?>
    <?php if ($type === QuestionType::Short) : ?>
        <?php if ($isOpen) : ?>
            <dl class="rl-bahas-isian">
                <?php if ($chosen !== null || $feedback['isian'] !== null) : ?>
                    <div><dt>Jawabanmu</dt><dd><?php echo esc_html($feedback['isian'] !== '' ? $feedback['isian'] : 'Kosong'); ?></dd></div>
                <?php endif; ?>
                <div><dt>Kunci</dt><dd><?php echo esc_html($feedback['kunci']); ?></dd></div>
            </dl>
        <?php endif; ?>
    <?php elseif ($type === QuestionType::Statements) : ?>
        <ol class="rl-bahas-opsi is-pernyataan">
            <?php foreach ($question->options as $option) : ?>
                <?php
                $mark = $marks[(int) $option->id] ?? null;
                $key = $feedback['skor'][(int) $option->id] > 0;
                $word = static fn (bool $isTrue): string => $isTrue ? 'Benar' : 'Salah';
                $notes = array_filter([$mark === null ? '' : "Jawabanmu: {$word($mark)}", $isOpen ? "Kunci: {$word($key)}" : '']);
                ?>
                <li class="<?php echo $isOpen && $mark !== null ? ($mark === $key ? 'is-kunci' : 'is-dipilih') : ''; ?>">
                    <?php echo wp_kses_post(QuestionHtml::display($option->body)); ?>
                    <?php echo QuestionImages::tag($option->image_id, 'Gambar pernyataan'); ?>
                    <?php echo $notes !== [] ? '<small>' . esc_html(implode(' · ', $notes)) . '</small>' : ''; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php else : ?>
        <ol class="rl-bahas-opsi">
            <?php foreach ($question->options as $option) : ?>
                <?php
                $isKey = $isOpen && $feedback['skor'][(int) $option->id] === $feedback['terbaik'];
                $isChosen = $type === QuestionType::Multiple ? $marks[(int) $option->id] ?? false : $chosen === (int) $option->id;
                $notes = array_filter([
                    $isChosen ? 'Jawabanmu' : '',
                    $isKey ? ($feedback['berbobot'] ? 'Skor tertinggi' : 'Kunci') : '',
                    $isOpen && $feedback['berbobot'] ? "Skor {$option->weight}" : '',
                ]);
                ?>
                <li class="<?php echo esc_attr(trim(($isKey ? 'is-kunci' : '') . ($isChosen ? ' is-dipilih' : ''))); ?>">
                    <?php echo wp_kses_post(QuestionHtml::display($option->body)); ?>
                    <?php echo QuestionImages::tag($option->image_id, 'Gambar pilihan'); ?>
                    <?php echo $notes !== [] ? '<small>' . esc_html(implode(' · ', $notes)) . '</small>' : ''; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if (! $isOpen) : ?>
        <p class="rl-pesan">Kunci dan pembahasannya terbuka setelah sesi yang memuat soal ini kamu selesaikan.</p>
    <?php elseif ($isFull && $feedback['pembahasan'] !== '') : ?>
        <div class="rl-bahas-urai"><?php echo wp_kses_post($feedback['pembahasan']); ?></div>
        <?php if ($feedback['sumber'] !== '') : ?>
            <p class="rl-bahas-sumber">Sumber:
                <?php if ($feedback['tautan'] !== '') : ?>
                    <a href="<?php echo esc_url($feedback['tautan']); ?>" target="_blank" rel="noopener"><?php echo esc_html($feedback['sumber']); ?></a>
                <?php else : ?>
                    <?php echo esc_html($feedback['sumber']); ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($isOpen && Assistant::canAskAbout($question)) : ?>
        <?php echo View::render('tanya-asisten', ['questionId' => (int) $question->id, 'isMissed' => ($chosen !== null || (string) $feedback['isian'] !== '') && ! $feedback['benar']]); ?>
    <?php endif; ?>
    <?php echo View::render('simpan-soal', ['questionId' => (int) $question->id, 'isSaved' => $isSaved]); ?>
    <p class="rl-bahas-lapor"><a href="<?php echo esc_url($feedback['lapor']); ?>" target="_blank" rel="noopener">Laporkan soal ini</a></p>
</div>
