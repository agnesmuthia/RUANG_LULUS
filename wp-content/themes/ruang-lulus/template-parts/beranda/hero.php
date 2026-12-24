<?php

declare(strict_types=1);

// Contoh soal penalaran matriks. Setiap kotak berisi empat petak bernomor searah jarum jam mulai dari kiri atas.
// Ke kanan, petak gelap maju satu langkah dan titik mundur satu langkah. Ke bawah, keduanya maju satu langkah.
$places = [['kiri atas', 0, 0], ['kanan atas', 1, 0], ['kanan bawah', 1, 1], ['kiri bawah', 0, 1]];
$cells = [];

foreach (range(0, 8) as $index) {
    [$row, $column] = [intdiv($index, 3), $index % 3];
    $cells[] = [($row + $column) % 4, ($row + 2 - $column) % 4];
}

$options = [[1, 2], [2, 0], $cells[8], [0, 1]];
$describe = static fn (int $tile, int $dot): string => "petak gelap {$places[$tile][0]}, titik {$places[$dot][0]}";
$descriptions = array_map(
    static fn (int $index): string => 'Kotak ' . ($index + 1) . ': ' . ($index === 8 ? 'belum diketahui' : $describe(...$cells[$index])),
    range(0, 8),
);
$box = static fn (int $tile, int $dot): string => sprintf(
    '<svg viewBox="0 0 48 48" aria-hidden="true"><rect class="g" x="%d" y="%d" width="22" height="22"/><path d="M24 2v44M2 24h44"/><rect class="l" x="2" y="2" width="44" height="44" rx="5"/><circle class="%s" cx="%d" cy="%d" r="5.5"/></svg>',
    2 + 22 * $places[$tile][1],
    2 + 22 * $places[$tile][2],
    $tile === $dot ? 't p' : 't',
    13 + 22 * $places[$dot][1],
    13 + 22 * $places[$dot][2],
);

?>
<div class="rl-hero-grid">
    <div class="rl-hero-t">
        <h1>Pilih ujianmu, masuk ke ruang belajarnya.</h1>
        <p class="rl-hero-p">Latihan soal, simulasi berwaktu, dan pembahasan untuk CPNS, TKA, UTBK, beasiswa, sampai TOEFL. Cukup satu akun.</p>
        <?php get_template_part('template-parts/cari', args: ['shortcuts' => ['CPNS', 'UTBK', 'TKA', 'LPDP', 'IELTS']]); ?>
    </div>
    <div class="rl-adegan">
        <?php rl_theme_svg('img/hero'); ?>
        <div class="rl-soal">
            <small>Contoh soal figural buatan kami</small>
            <p>Kotak mana yang melengkapi pola ini?</p>
            <div class="rl-matriks" role="img" aria-label="<?php echo esc_attr('Pola tiga baris dan tiga kolom. ' . implode('. ', $descriptions) . '.'); ?>">
                <?php foreach ($cells as $index => [$tile, $dot]) : ?>
                    <?php echo $index === 8 ? '<b>?</b>' : $box($tile, $dot); ?>
                <?php endforeach; ?>
            </div>
            <div class="rl-opsi rl-opsi-kotak">
                <?php foreach ($options as [$tile, $dot]) : ?>
                    <button type="button" aria-label="<?php echo esc_attr($describe($tile, $dot)); ?>"<?php echo [$tile, $dot] === $cells[8] ? ' data-benar' : ''; ?>><?php echo $box($tile, $dot); ?></button>
                <?php endforeach; ?>
            </div>
            <div aria-live="polite">
                <p class="rl-umpan" hidden>Belum tepat. Ikuti petak gelapnya dulu dari kiri ke kanan, lalu ikuti titiknya.</p>
                <p class="rl-umpan" hidden><strong>Benar, pintunya terbuka.</strong> Ke kanan, petak gelap maju satu langkah searah jarum jam, sedangkan titik mundur satu langkah.</p>
            </div>
        </div>
    </div>
</div>
