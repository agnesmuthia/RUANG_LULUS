<?php

declare(strict_types=1);

// Judul rencana terbit. Diganti data toko saat modul e-book dibuat di Phase 3.
$books = [
    ['Peta Belajar SKD CPNS', 'CPNS', 'img/ruang/asn', '#6B4EF0', '#fff'],
    ['Siap TKA Matematika SMA', 'TKA SMA', 'img/ruang/sekolah', '#21D4C2', '#17195C'],
    ['Taklukkan Penalaran UTBK', 'UTBK-SNBT', 'img/ruang/kampus', '#C9BEFF', '#17195C'],
    ['Esai dan Rencana Studi LPDP', 'LPDP', 'img/esai', '#17195C', '#fff'],
];
?>
<section class="rl-band" id="ebook">
    <div class="rl-w">
        <h2>E-book untuk belajar tanpa layar ujian</h2>
        <p class="rl-lead">Ringkasan materi dan latihan yang bisa dibaca kapan saja. Ini rencana terbitan pertama kami.</p>
        <ul class="rl-buku" tabindex="0" aria-label="Daftar e-book">
            <?php foreach ($books as [$title, $category, $art, $color, $ink]) : ?>
                <li>
                    <div class="rl-sampul" style="<?php echo esc_attr("--b:{$color};--k:{$ink}"); ?>">
                        <strong><?php echo esc_html($title); ?></strong>
                        <?php rl_theme_svg($art); ?>
                    </div>
                    <h3><?php echo esc_html($category); ?></h3>
                    <p>Sedang ditulis</p>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
