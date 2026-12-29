<?php

declare(strict_types=1);

// Contoh soal pola bilangan. Bilangan ketiga adalah hasil kali dikurangi jumlah dua bilangan pertama.
$rows = [[6, 4, '14'], [5, 7, '23'], [8, 3, '13'], [9, 6, '?']];
$options = [45, 33, 39, 48];
// Hanya ujian yang soalnya sudah terbit.
$names = array_column(rl_keyword_groups(), 'name');
$last = array_pop($names);
$exams = $last === null ? 'berbagai ujian' : implode(', ', $names) . ($names === [] ? '' : (count($names) > 1 ? ',' : '') . ' dan ') . $last;
?>
<div class="rl-hero-grid">
    <div class="rl-hero-t">
        <h1>Pilih ujianmu, masuk ke ruang belajarnya.</h1>
        <p class="rl-hero-p"><?php echo esc_html("Latihan soal, simulasi ujian online, dan pembahasan untuk {$exams}. Cukup satu akun."); ?></p>
        <?php get_template_part('template-parts/cari', args: ['shortcuts' => ['CPNS', 'UTBK', 'TKA', 'LPDP', 'IELTS']]); ?>
    </div>
    <div class="rl-adegan">
        <?php rl_theme_svg('img/hero'); ?>
        <div class="rl-soal">
            <strong class="rl-soal-label">Contoh soal CPNS</strong>
            <small>Mengikuti kisi-kisi terbaru</small>
            <p id="rl-contoh">Setiap baris mengikuti aturan yang sama. Berapa pengganti tanda tanya?</p>
            <table class="rl-pola" aria-labelledby="rl-contoh">
                <?php foreach ($rows as $row) : ?>
                    <tr>
                        <?php foreach ($row as $number) : ?>
                            <td<?php echo $number === '?' ? ' class="tanya"' : ''; ?>><?php echo esc_html((string) $number); ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </table>
            <div class="rl-opsi rl-opsi-4">
                <?php foreach ($options as $option) : ?>
                    <button type="button"<?php echo $option === 39 ? ' data-benar' : ''; ?>><?php echo esc_html((string) $option); ?></button>
                <?php endforeach; ?>
            </div>
            <div aria-live="polite">
                <p class="rl-umpan" hidden>Belum tepat. Kalikan dua bilangan pertama, lalu lihat selisihnya dengan bilangan ketiga.</p>
                <p class="rl-umpan" hidden><strong>Benar, pintunya terbuka.</strong> Hasil kali dikurangi jumlahnya: 9 × 6 = 54 dan 9 + 6 = 15, jadi 54 − 15 = 39.</p>
            </div>
        </div>
    </div>
</div>
