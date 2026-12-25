<?php

/**
 * Simulasi singkat di halaman ujian. Kunci dan skor tidak dicetak di sini, baru dikirim server setelah soalnya dijawab.
 *
 * @var array{exam: object, sections: list<array{id: int, name: string, questions: list<object>}>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\QuickTry;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Questions\Material;
use RuangLulus\Core\Questions\QuestionAudio;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionType;

defined('ABSPATH') || exit;

['exam' => $exam, 'sections' => $sections] = $data;

if ($sections === []) {
    // Hanya tim yang bisa sampai di sini sebelum soalnya terbit.
    if (current_user_can('edit_posts')) {
        echo '<p class="rl-pesan">Simulasi singkat akan tampil di sini setelah soal paket gratisnya diimpor dan diterbitkan. Pesan ini hanya terlihat oleh tim.</p>';
    }

    return;
}

$name = wp_specialchars_decode(get_term((int) $exam->term_id)->name);
$counts = array_map(static fn (array $section): string => count($section['questions']) . " {$section['name']}", $sections);
$items = array_merge(...array_map(
    static fn (array $section): array => array_map(static fn (object $question): array => [$section, $question], $section['questions']),
    $sections,
));
$total = count($items);
$minutes = QuickTry::minutes($exam, $total);
$weighted = array_column(array_filter(
    $sections,
    static fn (array $section): bool => array_all($section['questions'], static fn (object $question): bool => $question->type === QuestionType::Weighted->value),
), 'name');
// Nilai jawaban benar berbeda per ujian: 5 di SKD CPNS, 1 di TKA.
$values = array_values(array_unique(array_map(
    static fn (array $item): int => max(0, ...array_map(intval(...), array_column($item[1]->options, 'weight'))),
    array_filter($items, static fn (array $item): bool => ! in_array($item[0]['name'], $weighted, true)),
)));
$notes = [
    count($values) === 1 ? "Jawaban benar bernilai {$values[0]}." : '',
    $weighted === [] ? '' : 'Setiap pilihan pada ' . ExamRepository::join($weighted) . ' punya nilai sendiri, jadi pilih yang paling tepat.',
    'Ini contoh singkat, jadi hasilnya belum menggambarkan nilai ujian yang sebenarnya.',
];
?>
<section class="rl-coba" id="coba" aria-labelledby="rl-coba-judul"
    data-rl-coba="<?php echo esc_url(rest_url("ruang-lulus/v1/coba/{$exam->term_id}")); ?>" data-menit="<?php echo esc_attr((string) $minutes); ?>"
    <?php if (is_user_logged_in()) : ?>data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"<?php endif; ?>>
    <header>
        <h2 id="rl-coba-judul"><?php echo esc_html("Coba simulasi {$name} gratis"); ?></h2>
        <p><?php echo esc_html("{$total} soal dalam {$minutes} menit: " . ExamRepository::join($counts) . '. Kerjakan langsung di sini, tanpa daftar.'); ?></p>
        <?php if ($exam->status !== ExamStatus::Published->value) : ?>
            <p><strong>Draf, hanya terlihat oleh tim.</strong> Pengunjung melihatnya setelah paket gratisnya terbit.</p>
        <?php endif; ?>
    </header>

    <div class="rl-coba-bar" data-bar>
        <p><strong data-terjawab><?php echo esc_html("0 dari {$total}"); ?></strong> terjawab</p>
        <p data-petunjuk>Waktu mulai saat kamu menjawab soal pertama</p>
        <div class="rl-ujian-waktu" role="timer" aria-label="Sisa waktu" data-waktu><?php echo esc_html(sprintf('%02d.00', $minutes)); ?></div>
    </div>

    <div class="rl-coba-hasil" data-hasil-coba tabindex="-1" hidden>
        <h3>Hasil simulasimu</h3>
        <p class="rl-coba-total"><strong data-total></strong> <span data-maksimal></span></p>
        <dl data-nilai></dl>
        <p><?php echo esc_html(implode(' ', array_filter($notes))); ?></p>
        <a class="rl-btn n" href="#pilih-paket">Pilih paket</a>
        <button type="button" class="rl-btn garis" data-lihat>Lihat pembahasan</button>
        <button type="button" class="rl-btn garis" data-ulang>Ulangi</button>
    </div>

    <div class="rl-coba-isi">
        <div>
            <noscript><p class="rl-pesan">Simulasi singkat membutuhkan JavaScript. Nyalakan dulu di browsermu.</p></noscript>
            <?php foreach ($items as $index => [$section, $question]) : ?>
                <fieldset class="rl-ujian-soal" tabindex="-1" data-soal="<?php echo esc_attr($question->id); ?>"<?php echo $index === 0 ? '' : ' hidden'; ?>>
                    <legend>Soal <?php echo esc_html((string) ($index + 1)); ?> <span><?php echo esc_html("dari {$total}"); ?></span></legend>
                    <p class="rl-materi-soal"><?php echo Material::html($question, $section['id'], $section['name']); ?></p>
                    <div class="rl-ujian-tanya"><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
                    <?php echo QuestionImages::tag($question->image_id, 'Gambar untuk soal ' . ($index + 1), 'rl-ujian-gambar'); ?>
                    <?php echo QuestionAudio::tag($question->audio_id, 'Rekaman untuk soal ' . ($index + 1)); ?>
                    <?php echo View::render('jawaban-soal', ['question' => $question, 'answer' => null, 'isLocked' => false]); ?>
                    <div class="rl-ujian-bahas" data-bahas></div>
                </fieldset>
            <?php endforeach; ?>
            <div class="rl-coba-langkah">
                <button type="button" class="rl-btn garis" data-mundur disabled>Sebelumnya</button>
                <button type="button" class="rl-btn" data-maju>Berikutnya</button>
            </div>
        </div>
        <aside aria-label="Nomor soal">
            <div class="rl-ujian-nomor">
                <?php foreach ($items as $index => [, $question]) : ?>
                    <button type="button" data-ke="<?php echo esc_attr($question->id); ?>"><?php echo esc_html((string) ($index + 1)); ?></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="rl-btn n" data-kumpulkan>Kumpulkan</button>
            <p class="rl-coba-kabar" role="status" data-kabar></p>
        </aside>
    </div>

    <dialog class="rl-ujian-dialog" aria-labelledby="rl-coba-dialog">
        <h2 id="rl-coba-dialog">Kumpulkan sekarang?</h2>
        <p data-ringkas></p>
        <div>
            <button type="button" class="rl-btn garis" data-batal>Kembali mengerjakan</button>
            <button type="button" class="rl-btn" data-yakin>Ya, kumpulkan</button>
        </div>
    </dialog>
</section>
