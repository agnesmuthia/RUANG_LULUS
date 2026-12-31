<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;
?>
<form class="rl-form" method="post">
    <?php
    View::alert();
    View::action('masuk');
    View::field('email', 'Email', 'text', attributes: ['autocomplete' => 'username', 'inputmode' => 'email', 'required' => true]);
    View::field('password', 'Kata sandi', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
    ?>
    <input type="hidden" name="lanjut" value="<?php echo esc_attr(sanitize_key(wp_unslash($_GET['lanjut'] ?? ''))); ?>">
    <div class="rl-form-baris">
        <label class="rl-centang"><input type="checkbox" name="remember" value="1"><span>Ingat saya</span></label>
        <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">Lupa kata sandi?</a>
    </div>
    <button class="rl-btn" type="submit">Masuk</button>
    <p class="rl-form-kaki">Belum punya akun?</p>
    <a class="rl-btn garis" href="<?php echo esc_url(Pages::url('daftar')); ?>">Daftar jadi member</a>
</form>
<?php if (FormState::old('inactive') === '1') : ?>
    <form class="rl-form rl-form-kecil" method="post">
        <?php View::action('kirim_ulang'); ?>
        <input type="hidden" name="email" value="<?php echo esc_attr(FormState::old('email')); ?>">
        <p>Emailnya tidak ketemu? Cek folder spam, atau kirim ulang.</p>
        <button class="rl-btn garis" type="submit">Kirim ulang email aktivasi</button>
    </form>
<?php endif; ?>
