<?php

/**
 * Tempat menjawab satu soal, untuk lembar ujian dan simulasi singkat.
 * Kunci tidak boleh tercetak di sini. Untuk isian dan jawaban bertanda, option_id menunjukkan bahwa jawabannya tepat, jadi yang dibaca hanya response.
 *
 * @var array{question: object, answer: object|null, isLocked: bool} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Questions\MarkedAnswer;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionType;
use RuangLulus\Core\Questions\ShortAnswer;

defined('ABSPATH') || exit;

['question' => $question, 'answer' => $answer, 'isLocked' => $isLocked] = $data;
$type = QuestionType::from($question->type);
$response = (string) ($answer->response ?? '');
$marks = $type->hasMarks() ? MarkedAnswer::read($response) : [];
$isPictures = array_all($question->options, static fn (object $option): bool => $option->image_id !== null);
$content = static fn (object $option, string $alt): string => wp_kses_post(QuestionHtml::display($option->body)) . QuestionImages::tag($option->image_id, $alt);
?>
<?php if ($type->hint() !== '') : ?>
    <p class="rl-petunjuk-soal"><?php echo esc_html($type->hint()); ?></p>
<?php endif; ?>
<?php if ($type === QuestionType::Short) : ?>
    <div class="rl-isian rl-ujian-isian">
        <label for="rl-isian-<?php echo esc_attr($question->id); ?>">Jawabanmu</label>
        <input type="text" id="rl-isian-<?php echo esc_attr($question->id); ?>" name="isian[<?php echo esc_attr($question->id); ?>]"
            value="<?php echo esc_attr($response); ?>" maxlength="<?php echo esc_attr((string) ShortAnswer::MAX_LENGTH); ?>"
            autocomplete="off" autocapitalize="off" spellcheck="false"<?php disabled($isLocked); ?>>
    </div>
<?php elseif ($type === QuestionType::Statements) : ?>
    <div class="rl-pernyataan">
        <?php foreach ($question->options as $position => $option) : ?>
            <div role="radiogroup" aria-labelledby="rl-pernyataan-<?php echo esc_attr($option->id); ?>" data-opsi="<?php echo esc_attr($option->id); ?>">
                <div id="rl-pernyataan-<?php echo esc_attr($option->id); ?>"><?php echo $content($option, 'Gambar pernyataan ' . ($position + 1)); ?></div>
                <?php foreach ([1 => 'Benar', 0 => 'Salah'] as $mark => $label) : ?>
                    <label><input type="radio" name="tanda[<?php echo esc_attr($question->id); ?>][<?php echo esc_attr($option->id); ?>]" value="<?php echo esc_attr((string) $mark); ?>"
                        data-tanda="<?php echo esc_attr($option->id); ?>" autocomplete="off"<?php checked(($marks[(int) $option->id] ?? null) === (bool) $mark); ?><?php disabled($isLocked); ?>><?php echo esc_html($label); ?></label>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php else : ?>
    <div class="rl-ujian-opsi<?php echo $isPictures ? ' is-gambar' : ''; ?>">
        <?php foreach ($question->options as $position => $option) : ?>
            <?php $letter = chr(65 + $position); ?>
            <label data-opsi="<?php echo esc_attr($option->id); ?>">
                <?php if ($type === QuestionType::Multiple) : ?>
                    <input type="checkbox" name="tanda[<?php echo esc_attr($question->id); ?>][<?php echo esc_attr($option->id); ?>]" value="1"
                        data-tanda="<?php echo esc_attr($option->id); ?>" autocomplete="off"<?php checked($marks[(int) $option->id] ?? false); ?><?php disabled($isLocked); ?>>
                <?php else : ?>
                    <input type="radio" name="jawaban[<?php echo esc_attr($question->id); ?>]" value="<?php echo esc_attr($option->id); ?>"
                        autocomplete="off"<?php checked($answer->option_id ?? '', $option->id); ?><?php disabled($isLocked); ?>>
                <?php endif; ?>
                <b aria-hidden="true"><?php echo esc_html($letter); ?></b>
                <span><?php echo $content($option, "Pilihan {$letter}"); ?></span>
            </label>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
