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
    View::field('recovery_code', 'Kode pemulihan', 'text', '6 huruf dan angka, misalnya K7M2QX', ['autocomplete' => 'off', 'autocapitalize' => 'characters', 'spellcheck' => 'false', 'required' => true]);
    View::field('password', 'Kata sandi baru', 'password', attributes: ['autocomplete' => 'new-password', 'required' => true, 'minlength' => Registration::MIN_PASSWORD_LENGTH]);
    ?>
    <button class="rl-btn" type="submit">Ganti kata sandi</button>
</form>
<form class="rl-form rl-form-kecil" method="post">
    <h2>Tidak tahu kodenya?</h2>
    <p>Ganti kata sandi lewat Gmail. Tautannya hanya dikirim ke email yang sudah tersimpan di akunmu (untuk anak: email orang tua).</p>
    <?php
    View::action('sandi_email');
    View::field('login', 'Username atau Gmail', 'text', attributes: ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'required' => true]);
    ?>
    <button class="rl-btn garis" type="submit">Kirim tautan ke Gmail</button>
    <p class="rl-form-kaki">Belum pernah menambahkan email dan kodenya hilang? <a href="<?php echo esc_url(Pages::url('kontak')); ?>">Hubungi kami</a>.</p>
    <p class="rl-form-kaki"><a href="<?php echo esc_url(Pages::url('masuk')); ?>">Kembali ke halaman masuk</a></p>
</form>
