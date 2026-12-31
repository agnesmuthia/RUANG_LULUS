<?php

declare(strict_types=1);

use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;
?>
<form class="rl-form" method="post">
    <h2>Lupa kata sandi</h2>
    <p>Isi nama pengguna dan kode pemulihan yang kamu simpan saat mendaftar.</p>
    <?php
    View::alert();
    View::action('sandi_baru');
    View::field('username', 'Nama pengguna', 'text', attributes: ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'required' => true]);
    View::field('recovery_code', 'Kode pemulihan', 'text', 'Contoh bentuknya: ABCD-EFGH-JKMN', ['autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'required' => true]);
    View::field('password', 'Kata sandi baru', 'password', attributes: ['autocomplete' => 'new-password', 'required' => true, 'minlength' => Registration::MIN_PASSWORD_LENGTH]);
    ?>
    <button class="rl-btn" type="submit">Ganti kata sandi</button>
    <p class="rl-form-kaki">Kodenya hilang? Kalau akunmu dibuat dengan email, atau orang tuamu menyetujuinya lewat email,
        <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">minta tautan lewat email</a> dengan mengisi nama penggunamu.
        Selain itu, <a href="<?php echo esc_url(Pages::url('kontak')); ?>">hubungi kami</a>.</p>
    <p class="rl-form-kaki"><a href="<?php echo esc_url(Pages::url('masuk')); ?>">Kembali ke halaman masuk</a></p>
</form>
