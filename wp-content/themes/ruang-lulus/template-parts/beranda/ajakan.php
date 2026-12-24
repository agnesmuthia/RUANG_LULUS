<?php

declare(strict_types=1);

if (is_user_logged_in()) {
    return;
}
?>
<section class="rl-band rl-ajak">
    <div class="rl-w">
        <div>
            <h2>Pintunya sudah terbuka</h2>
            <p>Buat akun gratis dan pilih ujian yang kamu siapkan. Latihannya kami buka bertahap, dimulai dari CPNS.</p>
            <a class="rl-btn n" href="<?php echo esc_url(rl_url('daftar')); ?>">Daftar gratis</a>
        </div>
        <?php rl_theme_svg('img/ajakan'); ?>
    </div>
</section>
