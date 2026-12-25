<?php

/**
 * Contoh soal satu bidang SKD beserta pembahasannya. Pembahasan ditutup dulu supaya pembaca bisa mencoba menjawab.
 *
 * @var array{field: string, questions: list<object>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Questions\Material;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;

defined('ABSPATH') || exit;

['field' => $field, 'questions' => $questions] = $data;
$section = CivilGuide::facts()['sections'][$field];
$category = CivilGuide::field($field);
$exam = CivilGuide::exam();

if ($questions === [] || $category === null || $exam === null) {
    ?>
    <div class="rl-siap">
        <h2>Contoh soalnya sedang kami periksa</h2>
        <p>Halaman ini terisi sendiri setelah paket gratis CPNS terbit. Sambil menunggu, pelajari dulu materi yang diujikan.</p>
        <a class="rl-btn" href="<?php echo esc_url(Pages::url('kisi-kisi-skd-cpns')); ?>">Lihat kisi-kisi</a>
    </div>
    <?php
    return;
}

$isWeighted = $field === 'tkp';
?>
<div class="rl-dua">
<div class="rl-contoh">
    <div class="rl-contoh-buka">
        <p><strong>Ingin mengukur diri dulu?</strong> Soal di halaman ini juga ada di simulasi singkat. Kerjakan simulasinya sebelum membuka pembahasan, supaya nilaimu jujur.</p>
        <a class="rl-btn n" href="<?php echo esc_url("{$exam->url}#coba"); ?>">Coba simulasi gratis</a>
    </div>
    <p><?php echo esc_html("{$section['full']} ({$section['name']}) berisi {$section['questions']} soal di SKD CPNS " . CivilGuide::facts()['year'] . ". {$section['scoring']}, dan passing grade umumnya {$section['threshold']}. Berikut " . count($questions) . ' contoh soal latihan buatan Ruang Lulus yang mengikuti kisi-kisi resmi. Ini bukan soal asli dari BKN.'); ?></p>

    <ol class="rl-contoh-soal">
        <?php foreach ($questions as $question) : ?>
            <?php
            $feedback = AttemptApi::feedback($question, (object) ['option_id' => null, 'response' => '']);
            $options = $question->options;
            // Urutan tetap untuk setiap soal, tetapi kuncinya tidak selalu berada di huruf yang sama.
            usort($options, static fn (object $a, object $b): int => crc32("{$question->id}-{$a->id}") <=> crc32("{$question->id}-{$b->id}"));
            $letters = array_combine(array_column($options, 'id'), array_slice(range('A', 'Z'), 0, count($options)));
            $keys = array_filter($options, static fn (object $option): bool => $feedback['skor'][(int) $option->id] === $feedback['terbaik']);
            ?>
            <li id="soal-<?php echo esc_attr($question->id); ?>">
                <p class="rl-materi-soal"><?php echo Material::html($question, $category->id, ''); ?></p>
                <div class="rl-ujian-tanya"><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
                <?php echo QuestionImages::tag($question->image_id, 'Gambar soal ' . Material::label($question, $category->id), 'rl-ujian-gambar'); ?>
                <ul class="rl-contoh-opsi<?php echo array_all($options, static fn (object $option): bool => $option->image_id !== null) ? ' is-gambar' : ''; ?>">
                    <?php foreach ($options as $option) : ?>
                        <li>
                            <b><?php echo esc_html($letters[$option->id]); ?></b>
                            <span><?php echo wp_kses_post(QuestionHtml::display($option->body)); ?><?php echo QuestionImages::tag($option->image_id, "Pilihan {$letters[$option->id]}"); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <details>
                    <summary><?php echo $isWeighted ? 'Lihat skor dan pembahasan' : 'Lihat kunci dan pembahasan'; ?></summary>
                    <div>
                        <?php if ($isWeighted) : ?>
                            <p class="rl-bahas-kunci">Skor: <?php echo esc_html(implode(', ', array_map(static fn (object $option): string => "{$letters[$option->id]} = {$feedback['skor'][(int) $option->id]}", $options))); ?></p>
                        <?php else : ?>
                            <p class="rl-bahas-kunci">Kunci: <?php echo esc_html(implode(', ', array_map(static fn (object $option): string => $letters[$option->id], $keys))); ?></p>
                        <?php endif; ?>
                        <?php echo wp_kses_post($feedback['pembahasan']); ?>
                        <?php if ($feedback['sumber'] !== '') : ?>
                            <p class="rl-bahas-sumber">Sumber:
                                <?php if ($feedback['tautan'] !== '') : ?>
                                    <a href="<?php echo esc_url($feedback['tautan']); ?>" target="_blank" rel="noopener"><?php echo esc_html($feedback['sumber']); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html($feedback['sumber']); ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </details>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php echo AdSlot::html($category); ?>
</div>
<?php echo View::render('lanjut-panduan'); ?>
</div>
