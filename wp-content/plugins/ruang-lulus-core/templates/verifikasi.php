<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Account\GuardianConsents;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

$messages = [
    'cek-email' => ['Cek emailmu', 'Kalau alamatnya benar, email dari kami akan masuk dalam beberapa menit. Buka tautan di dalamnya untuk melanjutkan. Belum ada? Periksa folder spam.'],
    'cek-wali' => ['Minta orang tuamu membuka emailnya', 'Kami sudah mengirim email ke orang tua atau walimu. Setelah mereka menyetujui, kamu menerima email berisi tautan untuk masuk. Belum ada? Minta mereka memeriksa folder spam. Kalau alamatnya salah tulis, cukup daftar sekali lagi.'],
    'tunggu-wali' => ['Tinggal satu langkah lagi', 'Emailmu sudah terverifikasi. Kami sudah meminta persetujuan orang tua atau walimu lewat email. Kamu akan dikabari begitu mereka menyetujui.'],
    'wali-setuju' => ['Terima kasih, persetujuan Anda tersimpan', 'Akun anak Anda sudah aktif. Ia bisa langsung masuk dengan nama pengguna dan kata sandinya. Anda bisa meminta salinan atau penghapusan datanya kapan saja lewat kontak di Kebijakan Privasi.'],
    'sudah-setuju' => ['Akun ini sudah disetujui', 'Persetujuan Anda sudah tersimpan. Anak Anda bisa masuk dengan nama pengguna dan kata sandinya.'],
    'wali-tolak' => ['Akun sudah dihapus', 'Terima kasih atas jawaban Anda. Akun dan data pendaftarannya sudah kami hapus.'],
    'cek-sandi' => ['Cek emailmu', 'Kalau akunmu punya email tersimpan, tautan ganti kata sandi akan masuk dalam beberapa menit. Periksa juga folder spam. Tidak ada yang masuk? Pakai kode pemulihan atau hubungi kami.'],
    'email-tersimpan' => ['Email tersimpan', 'Sekarang kamu bisa ganti kata sandi lewat email itu.'],
    'email-dipakai' => ['Email tidak bisa dipakai', 'Email itu sudah dipakai akun lain. Coba email yang berbeda dari halaman Profil.'],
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
<?php elseif (($data['newEmail'] ?? null) !== null) : ?>
    <form class="rl-form" method="post">
        <h2>Konfirmasi email</h2>
        <p>Ketik kata sandi akunmu untuk menyimpan <strong><?php echo esc_html($data['newEmail']); ?></strong> sebagai cara ganti kata sandi.</p>
        <?php
        View::alert();
        View::action('simpan_email');
        View::field('password', 'Kata sandi', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
        ?>
        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $data['account']); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($data['token']); ?>">
        <button class="rl-btn" type="submit">Simpan email</button>
    </form>
<?php elseif ($user && $data['purpose'] === ActivationToken::Email) : ?>
    <form class="rl-form" method="post">
        <h2>Halo, <?php echo esc_html($user->display_name); ?></h2>
        <p>Ketik kata sandi yang kamu buat saat mendaftar untuk mengaktifkan akun.</p>
        <p>Nama penggunamu: <strong><?php echo esc_html($user->user_login); ?></strong></p>
        <?php
        View::alert();
        View::action('verifikasi_email');
        View::field('password', 'Kata sandi', 'password', attributes: ['autocomplete' => 'current-password', 'required' => true]);
        ?>
        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $user->ID); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($data['token']); ?>">
        <button class="rl-btn" type="submit">Aktifkan akun</button>
        <p class="rl-form-kaki"><a href="<?php echo esc_url(wp_lostpassword_url()); ?>">Lupa kata sandi?</a></p>
    </form>
<?php elseif ($user && $data['purpose'] === ActivationToken::Guardian) : ?>
    <form class="rl-form" method="post">
        <h2>Izinkan <?php echo esc_html($user->display_name); ?> belajar di sini?</h2>
        <p>
            RUANG LULUS adalah tempat latihan persiapan ujian.
            <?php if (($goals = array_column(Profile::targets($user->ID), 'name')) !== []) : ?>
                Tujuan belajar anak Anda: <strong>persiapan <?php echo esc_html(implode(', ', $goals)); ?></strong>.
            <?php endif; ?>
        </p>
        <?php
        View::alert();
        View::action('keputusan_wali');
        ?>
        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $user->ID); ?>">
        <input type="hidden" name="token" value="<?php echo esc_attr($data['token']); ?>">
        <p>Dengan menekan tombol di bawah, saya menyatakan bahwa saya orang tua atau walinya dan setuju akun ini dibuat.</p>
        <button class="rl-btn rl-verifikasi" type="submit" name="keputusan" value="setuju">VERIFIKASI</button>
        <p>Manfaat akun ini:</p>
        <ul>
            <?php foreach (GuardianConsents::BENEFITS as $benefit) : ?>
                <li><?php echo esc_html($benefit); ?></li>
            <?php endforeach; ?>
        </ul>
        <p>Data yang kami simpan:</p>
        <ul>
            <li>nama, nama pengguna, dan tanggal lahir anak</li>
            <li>email Anda sebagai bukti persetujuan</li>
            <li>ujian yang dipilih, jawaban latihan, dan nilainya</li>
        </ul>
        <p>
            Data ini tidak ditampilkan kepada pengguna lain.
            <a href="<?php echo esc_url(get_privacy_policy_url()); ?>" target="_blank">Baca Kebijakan Privasi</a>
        </p>
        <button class="rl-btn garis" type="submit" name="keputusan" value="tolak">Tolak dan hapus akun</button>
    </form>
<?php else : ?>
    <form class="rl-form" method="post">
        <h2>Tautan sudah tidak berlaku</h2>
        <p>Tautan ini sudah dipakai, atau sudah diganti oleh pendaftaran yang lebih baru. Kalau akunnya belum aktif, minta email baru.</p>
        <?php
        View::action('kirim_ulang');
        View::field('username', 'Nama pengguna anak atau email orang tua', 'text', attributes: ['autocapitalize' => 'none', 'required' => true]);
        ?>
        <button class="rl-btn" type="submit">Kirim tautan baru</button>
        <p class="rl-form-kaki">Akun sudah aktif? <a href="<?php echo esc_url(Pages::url('masuk')); ?>">Masuk</a></p>
    </form>
<?php endif; ?>
