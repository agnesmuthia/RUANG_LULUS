<?php

declare(strict_types=1);

use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;

defined('ABSPATH') || exit;

[$title, $text, $button, $page] = match (FormState::old('next')) {
    'wali' => [
        'Simpan kode ini, lalu minta orang tuamu membuka emailnya',
        'Akunmu aktif setelah orang tua atau wali menyetujui lewat email yang baru kami kirim. Belum ada? Minta mereka memeriksa folder spam.',
        'Sudah saya simpan',
        'masuk',
    ],
    'masuk' => ['Kata sandi sudah diganti', 'Kode lama tidak berlaku lagi. Simpan kode yang baru ini.', 'Sudah saya simpan, masuk', 'masuk'],
    'profil' => ['Ini kode pemulihan barumu', 'Kode lama tidak berlaku lagi.', 'Sudah saya simpan', 'profil'],
    default => ['Akunmu sudah jadi', 'Simpan kode di bawah ini sebelum lanjut.', 'Sudah saya simpan, mulai belajar', 'dasbor'],
};
?>
<div class="rl-form rl-kode">
    <h2><?php echo esc_html($title); ?></h2>
    <p><?php echo esc_html($text); ?></p>
    <p>Nama pengguna: <strong><?php echo esc_html(FormState::old('username')); ?></strong></p>
    <p>Kode pemulihan:</p>
    <p data-rl-kode style="font-size:1.6rem;font-weight:700;letter-spacing:.08em;user-select:all"><?php echo esc_html(FormState::old('kode')); ?></p>
    <p><strong>Foto atau catat kode ini.</strong> Kalau lupa kata sandi, hanya kode ini yang bisa membuka akunmu lagi. Kode tidak akan ditampilkan lagi.</p>
    <a class="rl-btn" href="<?php echo esc_url(Pages::url($page)); ?>"><?php echo esc_html($button); ?></a>
</div>
