<?php

/** Bagian bawah halaman CPNS: kalkulator nilai, tautan panduan, dan tanya jawab. */

declare(strict_types=1);

use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;

defined('ABSPATH') || exit;

$facts = CivilGuide::facts();
$sections = $facts['sections'];
$total = array_sum(array_column($sections, 'questions'));
$list = static fn (string $key, string $unit = ''): string => implode(', ', array_map(static fn (array $section): string => "{$section['name']} {$section[$key]}{$unit}", $sections));
$schedule = CivilGuide::schedule();
$questions = [
    ...(CivilGuide::trialExam() === null ? [] : [['Apakah simulasi CPNS ini gratis?', 'Ya. Simulasi singkat di atas bisa dikerjakan tanpa akun. Paket 1 yang berisi ' . $total . ' soal juga gratis, cukup daftar supaya nilaimu tersimpan.']]),
    ['Berapa jumlah soal dan waktu SKD CPNS ' . $facts['year'] . '?', "Ada {$total} soal dalam {$facts['minutes']} menit: {$list('questions', ' soal')}."],
    ["Berapa passing grade SKD CPNS {$facts['year']}?", "Untuk kebutuhan umum: {$list('threshold')}. Kebutuhan khusus memakai batas yang berbeda."],
    ['Apakah soal di sini soal asli dari BKN?', 'Bukan. Semua soal adalah latihan yang kami tulis sendiri mengikuti kisi-kisi resmi.'],
    ['Apakah jawaban salah mengurangi nilai?', 'Tidak. Di TWK dan TIU, jawaban salah atau kosong bernilai 0. Di TKP, setiap pilihan bernilai 1 sampai 5, dan hanya soal kosong yang bernilai 0.'],
    ...($schedule === '' ? [] : [["Kapan SKD CPNS {$facts['year']} dilaksanakan?", 'Menurut jadwal yang kami periksa pada ' . CivilGuide::checkedOn() . ", SKD berlangsung {$schedule}. Jadwal bisa berubah, jadi pantau akun SSCASN milikmu.", $facts['schedule']]]),
];
?>
<section class="rl-bekal" aria-labelledby="rl-bekal">
    <?php echo View::render('kalkulator-skd'); ?>
    <div>
        <h2 id="rl-bekal">Panduan SKD CPNS <?php echo esc_html((string) $facts['year']); ?></h2>
        <?php echo View::render('tautan-panduan'); ?>
    </div>
</section>
<section class="rl-tanya" aria-labelledby="rl-tanya">
    <h2 id="rl-tanya">Yang sering ditanyakan</h2>
    <div>
        <?php foreach ($questions as $item) : ?>
            <details>
                <summary><?php echo esc_html($item[0]); ?></summary>
                <p>
                    <?php echo esc_html($item[1]); ?>
                    <?php if (isset($item[2])) : ?>
                        <a href="<?php echo esc_url($item[2]['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html("Sumber: {$item[2]['source']}"); ?></a>
                    <?php endif; ?>
                </p>
            </details>
        <?php endforeach; ?>
        <?php echo CivilGuide::source(); ?>
    </div>
</section>
