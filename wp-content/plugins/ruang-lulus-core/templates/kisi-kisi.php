<?php

/** Kisi-kisi SKD CPNS: jumlah soal, waktu, dan nama materi resmi setiap bidang. */

declare(strict_types=1);

use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Lessons;

defined('ABSPATH') || exit;

$facts = CivilGuide::facts();
$total = array_sum(array_column($facts['sections'], 'questions'));
$exam = CivilGuide::exam();
$links = CivilGuide::links();
?>
<div class="rl-dua">
<div class="rl-panduan">
    <p class="rl-panduan-buka"><?php echo esc_html("SKD CPNS {$facts['year']} terdiri dari {$total} soal yang dikerjakan dalam {$facts['minutes']} menit: " . implode(', ', array_map(static fn (array $section): string => "{$section['name']} {$section['questions']} soal", $facts['sections'])) . '. Nilai tertingginya ' . CivilGuide::maximum() . '.'); ?></p>
    <table>
        <thead><tr><th scope="col">Tes</th><th scope="col">Soal</th><th scope="col">Penilaian</th><th scope="col">Nilai maksimal</th></tr></thead>
        <tbody>
            <?php foreach ($facts['sections'] as $slug => $section) : ?>
                <tr><th scope="row"><?php echo esc_html($section['name']); ?></th><td><?php echo esc_html((string) $section['questions']); ?></td><td><?php echo esc_html($section['scoring']); ?></td><td><?php echo esc_html((string) CivilGuide::maximum($slug)); ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php echo CivilGuide::source(); ?>

    <?php foreach ($facts['sections'] as $slug => $section) : ?>
        <?php $category = CivilGuide::field($slug); ?>
        <section aria-labelledby="kisi-<?php echo esc_attr($slug); ?>">
            <h2 id="kisi-<?php echo esc_attr($slug); ?>">Kisi-kisi <?php echo esc_html("{$section['name']}, {$section['full']}"); ?></h2>
            <dl>
                <?php foreach ($section['topics'] as $topic => $text) : ?>
                    <div><dt><?php echo esc_html($topic); ?></dt><dd><?php echo esc_html($text); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <p class="rl-panduan-aksi">
                <?php if ($category !== null && Lessons::exist($category)) : ?>
                    <a class="rl-btn" href="<?php echo esc_url($category->url); ?>">Pelajari materi <?php echo esc_html($section['name']); ?></a>
                <?php endif; ?>
                <?php if (isset($links["Contoh soal {$section['name']}"])) : ?>
                    <a class="rl-btn garis" href="<?php echo esc_url($links["Contoh soal {$section['name']}"]); ?>">Contoh soal <?php echo esc_html($section['name']); ?></a>
                <?php endif; ?>
            </p>
        </section>
    <?php endforeach; ?>
    <p>Nama materinya mengikuti peraturan. Penjelasan singkat di sampingnya ditulis Ruang Lulus untuk membantumu memahami bentuk soalnya.</p>

    <h2>Cara membagi waktu</h2>
    <p><?php echo esc_html("Dengan {$facts['minutes']} menit untuk {$total} soal, rata-rata hanya ada " . (int) floor($facts['minutes'] * 60 / $total) . ' detik per soal. Semua tes berada dalam satu waktu, jadi kamu bebas mulai dari mana saja.'); ?></p>
    <ol>
        <li>Kerjakan dulu soal yang langsung kamu tahu, lalu tandai yang ragu.</li>
        <li>Sisakan waktu lebih panjang untuk hitungan dan gambar di TIU.</li>
        <li>Jangan biarkan soal kosong. Jawaban salah tidak mengurangi nilai, dan setiap pilihan TKP tetap memberi poin.</li>
    </ol>
    <p class="rl-panduan-aksi">
        <?php if ($exam !== null) : ?>
            <a class="rl-btn" href="<?php echo esc_url("{$exam->url}#paket"); ?>">Latihan dengan waktu sungguhan</a>
        <?php endif; ?>
        <a class="rl-btn garis" href="<?php echo esc_url(Pages::url('passing-grade-skd-cpns')); ?>">Lihat passing grade</a>
    </p>
    <?php echo AdSlot::html($exam); ?>
</div>
<?php echo View::render('lanjut-panduan'); ?>
</div>
