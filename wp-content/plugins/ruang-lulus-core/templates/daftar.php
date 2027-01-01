<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Account\UsernameApi;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

if (FormState::old('kode') !== '') {
    echo View::render('kode-pemulihan');

    return;
}

wp_enqueue_script_module('rl-nama-pengguna', plugins_url('assets/nama-pengguna.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/nama-pengguna.js'));
?>
<form class="rl-form" method="post" data-rl-daftar data-cek-nama="<?php echo esc_url(UsernameApi::url()); ?>" data-usia-dewasa="<?php echo esc_attr((string) Settings::ADULT_AGE); ?>">
    <?php
    View::alert();
    View::action('daftar');
    View::field('full_name', 'Nama', attributes: ['autocomplete' => 'name', 'required' => true, 'maxlength' => 60]);
    View::field('username', 'Nama pengguna', 'text', 'Bebas, dipakai untuk masuk. 3 sampai 30 huruf atau angka, tanpa spasi.', [
        'autocomplete' => 'username',
        'autocapitalize' => 'none',
        'spellcheck' => 'false',
        'required' => true,
        'maxlength' => 30,
        'pattern' => Registration::USERNAME_PATTERN,
    ]);
    View::field(
        'password',
        'Kata sandi',
        'password',
        'Minimal ' . Registration::MIN_PASSWORD_LENGTH . ' karakter. Kalimat pendek lebih mudah diingat.',
        ['autocomplete' => 'new-password', 'required' => true, 'minlength' => Registration::MIN_PASSWORD_LENGTH],
    );
    View::birthDate('Tanggal lahir', 'Tidak ditampilkan ke siapa pun.');
    $age = Registration::age(FormState::old('birth_date'));
    ?>
    <div class="rl-wali<?php echo $age !== null && $age < Settings::ADULT_AGE ? ' is-perlu' : ''; ?>" data-rl-wali>
        <?php
        View::field(
            'guardian_email',
            'Email orang tua atau wali',
            'email',
            'Wajib bila usiamu di bawah 18 tahun. Pakai email yang masih aktif, karena tautan persetujuannya kami kirim ke sana.',
        );
        $exams = [];

        foreach (Catalog::rooms() as $room) {
            $exams[$room->name] = array_column(Catalog::childrenOf($room->id), 'name', 'id');
        }

        View::select('goal', 'Tujuan belajarmu', array_filter($exams), 'Ujian yang ingin kamu siapkan. Kami tunjukkan kepada orang tua atau walimu.');
        ?>
    </div>
    <div class="rl-jebakan" aria-hidden="true">
        <label for="rl-website">Biarkan kosong</label>
        <input type="text" name="website" id="rl-website" tabindex="-1" autocomplete="off">
    </div>
    <label class="rl-centang">
        <input type="checkbox" name="agree" value="1" required>
        <span>
            Saya setuju dengan
            <a href="<?php echo esc_url(get_privacy_policy_url()); ?>" target="_blank">Kebijakan Privasi</a> dan
            <a href="<?php echo esc_url(Registration::termsUrl()); ?>" target="_blank">Syarat Layanan</a>.
        </span>
    </label>
    <button class="rl-btn" type="submit">Buat akun gratis</button>
    <p class="rl-form-kaki">Sudah punya akun? <a href="<?php echo esc_url(Pages::url('masuk')); ?>">Masuk</a></p>
</form>
