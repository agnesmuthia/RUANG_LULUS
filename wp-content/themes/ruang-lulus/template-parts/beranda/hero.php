<?php

declare(strict_types=1);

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
            <small>Contoh soal numerik buatan kami</small>
            <p>Rapat dimulai pukul 09.40 dan berlangsung 95 menit. Pukul berapa rapat selesai?</p>
            <div class="rl-opsi">
                <button type="button">11.05</button>
                <button type="button" data-benar>11.15</button>
                <button type="button">11.25</button>
                <button type="button">11.35</button>
            </div>
            <div aria-live="polite">
                <p class="rl-umpan" hidden>Belum tepat. Coba pecah 95 menit menjadi 1 jam dan 35 menit.</p>
                <p class="rl-umpan" hidden><strong>Benar, pintunya terbuka.</strong> 09.40 ditambah 1 jam menjadi 10.40, ditambah 35 menit menjadi 11.15.</p>
            </div>
        </div>
    </div>
</div>
