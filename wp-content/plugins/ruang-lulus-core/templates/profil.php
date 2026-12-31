<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

['user' => $user, 'targets' => $targets, 'goal' => $goal] = $data;
$name = FormState::old('full_name') ?: $user->display_name;

if (FormState::old('kode') !== '') {
    echo View::render('kode-pemulihan');

    return;
}
?>
<div class="rl-profil">
    <p><a class="rl-tautan" href="<?php echo esc_url(Pages::url('dasbor')); ?>">Kembali ke dasbor</a></p>
    <?php if ($data['saved'] && ! FormState::hasErrors()) : ?>
        <p class="rl-pesan" role="status">Perubahan tersimpan.</p>
    <?php endif; ?>

    <form class="rl-kotak" method="post">
        <h2>Data dan target belajar</h2>
        <?php
        View::action('profil');
        View::field('full_name', 'Nama', attributes: ['value' => $name, 'autocomplete' => 'name', 'required' => true, 'maxlength' => 60]);
        ?>
        <div class="rl-isian">
            <label for="rl-pengguna-tetap">Nama pengguna</label>
            <input id="rl-pengguna-tetap" type="text" value="<?php echo esc_attr($user->user_login); ?>" disabled>
        </div>
        <div class="rl-isian">
            <label for="rl-daily_goal">Target soal per hari</label>
            <select name="daily_goal" id="rl-daily_goal">
                <?php foreach (Profile::DAILY_GOALS as $option) : ?>
                    <option value="<?php echo esc_attr((string) $option); ?>" <?php selected($option, $goal); ?>>
                        <?php echo esc_html("{$option} soal"); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php echo View::render('pilih-target', ['targets' => $targets]); ?>
        <button class="rl-btn" type="submit">Simpan perubahan</button>
    </form>

    <section class="rl-kotak">
        <h2>Kata sandi dan kode pemulihan</h2>
        <p>Kode pemulihan dipakai bila kamu lupa kata sandi. Belum punya, atau kodenya hilang? Buat yang baru.</p>
        <form method="post">
            <?php
            View::action('kode_baru');
            View::field('current_password', 'Kata sandimu sekarang', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
            ?>
            <button class="rl-btn garis" type="submit">Buat kode pemulihan baru</button>
        </form>
        <p><a class="rl-tautan" href="<?php echo esc_url(add_query_arg('lupa', '1', Pages::url('masuk'))); ?>">Ganti kata sandi</a></p>
    </section>

    <section class="rl-kotak" id="rl-gmail">
        <h2>Gmail untuk ganti kata sandi (opsional)</h2>
        <?php if ($user->user_email !== '') : ?>
            <p>Tersimpan: <strong><?php echo esc_html($user->user_email); ?></strong>. Isi di bawah hanya bila ingin menggantinya.</p>
        <?php else : ?>
            <p>Kalau lupa kata sandi dan kodenya, tautan ganti sandi dikirim ke sini.</p>
        <?php endif; ?>
        <form method="post">
            <?php
            View::action('email_pemulihan');
            View::field('recovery_email', 'Gmail atau email lain', 'email', attributes: ['autocomplete' => 'email', 'required' => true]);
            View::field('email_password', 'Kata sandimu sekarang', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
            ?>
            <button class="rl-btn garis" type="submit">Kirim tautan konfirmasi</button>
        </form>
    </section>

    <?php if (in_array(Roles::STUDENT, $user->roles, true) && count($user->roles) === 1) : ?>
        <details class="rl-kotak" <?php echo FormState::error('password') !== '' ? 'open' : ''; ?>>
            <summary>Hapus akun</summary>
            <form method="post">
                <p>Semua data belajar dan data pribadimu dihapus permanen dan tidak bisa dikembalikan.</p>
                <?php
                View::action('hapus_akun');
                View::field('password', 'Ketik kata sandi untuk memastikan', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
                ?>
                <button class="rl-btn bahaya" type="submit">Hapus akun saya</button>
            </form>
        </details>
    <?php endif; ?>
</div>
