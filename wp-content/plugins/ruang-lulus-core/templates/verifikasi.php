<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

$messages = [
    'cek-email' => ['Cek emailmu', 'Kalau alamatnya benar, email dari kami akan masuk dalam beberapa menit. Buka tautan di dalamnya untuk melanjutkan. Belum ada? Periksa folder spam.'],
    'tunggu-wali' => ['Tinggal satu langkah lagi', 'Emailmu sudah terverifikasi. Kami sudah meminta persetujuan orang tua atau walimu lewat email. Kamu akan dikabari begitu mereka menyetujui.'],
    'wali-setuju' => ['Terima kasih, persetujuan Anda tersimpan', 'Akun anak Anda sudah aktif. Anda bisa meminta salinan atau penghapusan datanya kapan saja lewat kontak di Kebijakan Privasi.'],
    'wali-tolak' => ['Akun sudah dihapus', 'Terima kasih atas jawaban Anda. Akun dan data pendaftarannya sudah kami hapus.'],
    'akun-dihapus' => ['Akunmu sudah dihapus', 'Data belajar dan data pribadimu sudah dihapus dari RUANG LULUS. Semoga sukses dengan ujianmu.'],
];
$user = $data['user'];
?>
<?php if (isset($messages[$data['info']])) : ?>
    <div class="rl-form">
        <h2><?php echo esc_html($messages[$data['info']][0]); ?></h2>
        <p><?php echo esc_html($messages[$data['info']][1]); ?></p>
        <a class="rl-btn garis" href="<?php echo esc_url(home_url('/')); ?>">Ke beranda</a>
    </div>
<?php elseif ($user && $data['purpose'] === ActivationToken::Email) : ?>
    <form class="rl-form" method="post">
        <h2>Halo, <?php echo esc_html($user->display_name); ?></h2>
        <p>Ketik kata sandi yang kamu buat saat mendaftar untuk mengaktifkan akun.</p>
        <?php
        View::alert();
        View::action('verifikasi_email');
        View::field('password', 'Kata sandi', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
        ?>
        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $user->ID); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($data['token']); ?>">
        <button class="rl-btn" type="submit">Aktifkan akun</button>
    </form>
<?php elseif ($user && $data['purpose'] === ActivationToken::Guardian) : ?>
    <form class="rl-form" method="post">
        <h2>Izinkan <?php echo esc_html($user->display_name); ?> belajar di sini?</h2>
        <p>RUANG LULUS adalah platform latihan persiapan ujian. Data yang kami simpan:</p>
        <ul>
            <li>nama, email, dan tanggal lahir anak</li>
            <li>email Anda sebagai bukti persetujuan</li>
            <li>ujian yang dipilih, jawaban latihan, dan nilainya</li>
        </ul>
        <p>
            Data ini tidak ditampilkan kepada pengguna lain.
            <a href="<?php echo esc_url(get_privacy_policy_url()); ?>" target="_blank">Baca Kebijakan Privasi</a>
        </p>
        <?php
        View::alert();
        View::action('keputusan_wali');
        ?>
        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $user->ID); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($data['token']); ?>">
        <button class="rl-btn" type="submit" name="keputusan" value="setuju">Saya orang tua atau walinya, dan setuju</button>
        <button class="rl-btn garis" type="submit" name="keputusan" value="tolak">Tolak dan hapus akun</button>
    </form>
<?php else : ?>
    <form class="rl-form" method="post">
        <h2>Tautan sudah tidak berlaku</h2>
        <p>Tautan ini sudah dipakai atau lebih dari 3 hari. Kalau akunmu belum aktif, minta tautan baru.</p>
        <?php
        View::action('kirim_ulang');
        View::field('email', 'Email yang dipakai mendaftar', 'email', attributes: ['autocomplete' => 'email', 'required' => true]);
        ?>
        <button class="rl-btn" type="submit">Kirim tautan baru</button>
        <p class="rl-form-kaki">Akun sudah aktif? <a href="<?php echo esc_url(Pages::url('masuk')); ?>">Masuk</a></p>
    </form>
<?php endif; ?>
