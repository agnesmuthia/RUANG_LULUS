<?php

/** Passing grade SKD CPNS, kalkulator nilai, dan jumlah jawaban benar yang dibutuhkan. */

declare(strict_types=1);

use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;

defined('ABSPATH') || exit;

$facts = CivilGuide::facts();
$sections = $facts['sections'];
$exam = CivilGuide::exam();
$right = static fn (string $slug): int => (int) ceil($sections[$slug]['threshold'] / 5);
$average = number_format($sections['tkp']['threshold'] / $sections['tkp']['questions'], 1, ',', '.');
?>
<div class="rl-dua">
<div class="rl-panduan">
    <p class="rl-panduan-buka"><?php echo esc_html("Untuk kebutuhan umum, passing grade SKD CPNS {$facts['year']} adalah " . implode(', ', array_map(static fn (array $section): string => "{$section['name']} {$section['threshold']}", $sections)) . '. Ketiganya harus terlewati sekaligus.'); ?></p>
    <table>
        <thead><tr><th scope="col">Tes</th><th scope="col">Batas umum</th><th scope="col">Nilai maksimal</th><th scope="col">Minimal</th></tr></thead>
        <tbody>
            <tr><th scope="row">TWK</th><td><?php echo esc_html((string) $sections['twk']['threshold']); ?></td><td><?php echo esc_html((string) CivilGuide::maximum('twk')); ?></td><td><?php echo esc_html("{$right('twk')} dari {$sections['twk']['questions']} soal benar"); ?></td></tr>
            <tr><th scope="row">TIU</th><td><?php echo esc_html((string) $sections['tiu']['threshold']); ?></td><td><?php echo esc_html((string) CivilGuide::maximum('tiu')); ?></td><td><?php echo esc_html("{$right('tiu')} dari {$sections['tiu']['questions']} soal benar"); ?></td></tr>
            <tr><th scope="row">TKP</th><td><?php echo esc_html((string) $sections['tkp']['threshold']); ?></td><td><?php echo esc_html((string) CivilGuide::maximum('tkp')); ?></td><td><?php echo esc_html("Sekitar {$average} poin per soal"); ?></td></tr>
        </tbody>
    </table>
    <?php echo CivilGuide::source(); ?>

    <?php echo View::render('kalkulator-skd'); ?>

    <h2>Passing grade kebutuhan khusus</h2>
    <p>Kelompok ini memakai nilai total SKD dan nilai TIU, bukan batas untuk setiap tes.</p>
    <table>
        <thead><tr><th scope="col">Kebutuhan</th><th scope="col">Total minimal</th><th scope="col">TIU minimal</th></tr></thead>
        <tbody>
            <?php foreach ($facts['special'] as $group) : ?>
                <tr><th scope="row"><?php echo esc_html($group['name']); ?></th><td><?php echo esc_html((string) $group['total']); ?></td><td><?php echo esc_html((string) $group['tiu']); ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p><?php echo esc_html("Pelamar disabilitas sensorik netra pada kebutuhan khusus disabilitas mendapat waktu {$facts['minutes_blind']} menit."); ?></p>

    <h2>Melewati passing grade belum berarti lanjut ke SKB</h2>
    <p>Peserta yang bisa ikut SKB paling banyak tiga kali jumlah kebutuhan jabatannya, dipilih dari peringkat nilai terbaik. Jadi bila formasinya hanya satu, paling banyak tiga orang yang lanjut. Karena itu, jadikan passing grade sebagai batas terendah, bukan target.</p>

    <h2>Cara menaikkan nilai</h2>
    <ol>
        <li>Kerjakan satu simulasi lengkap untuk mengetahui nilai awalmu.</li>
        <li>Masukkan nilainya ke kalkulator di atas, lalu cari tes yang paling dekat dengan batas atau masih di bawahnya.</li>
        <li>Pelajari materinya dari <a href="<?php echo esc_url(Pages::url('kisi-kisi-skd-cpns')); ?>">kisi-kisi resmi</a>, lalu ulangi simulasi dengan soal yang berbeda.</li>
    </ol>
    <?php if ($exam !== null) : ?>
        <p class="rl-panduan-aksi"><a class="rl-btn" href="<?php echo esc_url("{$exam->url}#paket"); ?>">Mulai simulasi CPNS gratis</a></p>
    <?php endif; ?>
    <?php echo AdSlot::html($exam); ?>
</div>
<?php echo View::render('lanjut-panduan'); ?>
</div>
