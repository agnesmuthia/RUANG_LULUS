<?php

/**
 * Pilihan jawaban satu soal di simulasi singkat.
 *
 * @var array{question: object, isShort: bool} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\ShortAnswer;

defined('ABSPATH') || exit;

['question' => $question, 'isShort' => $isShort] = $data;
?>
<?php if ($isShort) : ?>
    <div class="rl-isian rl-ujian-isian">
        <label for="rl-coba-<?php echo esc_attr($question->id); ?>">Jawabanmu</label>
        <input type="text" id="rl-coba-<?php echo esc_attr($question->id); ?>" maxlength="<?php echo esc_attr((string) ShortAnswer::MAX_LENGTH); ?>" autocomplete="off" autocapitalize="off" spellcheck="false">
    </div>
<?php else : ?>
    <div class="rl-ujian-opsi<?php echo array_all($question->options, static fn (object $option): bool => $option->image_id !== null) ? ' is-gambar' : ''; ?>">
        <?php foreach ($question->options as $position => $option) : ?>
            <label data-opsi="<?php echo esc_attr($option->id); ?>">
                <input type="radio" name="coba-<?php echo esc_attr($question->id); ?>" value="<?php echo esc_attr($option->id); ?>" autocomplete="off">
                <b aria-hidden="true"><?php echo esc_html(chr(65 + $position)); ?></b>
                <span><?php echo wp_kses_post(QuestionHtml::display($option->body)); ?><?php echo QuestionImages::tag($option->image_id, 'Pilihan ' . chr(65 + $position)); ?></span>
            </label>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
