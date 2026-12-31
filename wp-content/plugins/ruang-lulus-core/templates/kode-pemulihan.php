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
    <p><strong>Tulis di catatan HP-mu.</strong> Kode ini dipakai kalau lupa kata sandi, dan tidak akan ditampilkan lagi.</p>
    <a class="rl-btn" href="<?php echo esc_url(Pages::url($page)); ?>"><?php echo esc_html($button); ?></a>
    <?php if (FormState::old('next') === 'dasbor') : ?>
        <p class="rl-form-kaki"><a href="<?php echo esc_url(Pages::url('profil') . '#rl-gmail'); ?>">Tambah Gmail juga (opsional)</a>, supaya tetap bisa ganti kata sandi kalau kodenya hilang.</p>
    <?php endif; ?>
</div>
