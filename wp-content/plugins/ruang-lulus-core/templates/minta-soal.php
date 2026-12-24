<?php

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Requests\RequestForm;
use RuangLulus\Core\Requests\RequestRepository;

defined('ABSPATH') || exit;

if (($_GET['info'] ?? '') === 'terkirim' && ! FormState::hasErrors()) :
    ?>
    <div class="rl-form">
        <p class="rl-pesan" role="status">Permintaanmu sudah kami terima. Terima kasih.</p>
        <p>Kami membaca semua permintaan, lalu memilih yang paling banyak dibutuhkan untuk dibuat lebih dulu.</p>
        <p><a href="<?php echo esc_url(Pages::url('minta-soal')); ?>">Kirim permintaan lain</a></p>
    </div>
    <?php
    return;
endif;

$privacy = get_privacy_policy_url();
$error = FormState::error('message');
?>
<form class="rl-form" method="post" action="<?php echo esc_url(Pages::url('minta-soal')); ?>">
    <p>Ada tipe soal yang ingin kamu lihat contoh dan pembahasannya? Ceritakan di sini. Pesannya langsung masuk ke pengembang Ruang Lulus.</p>
    <?php
    View::alert();
    View::action('minta_soal');
    ?>
    <div class="rl-isian">
        <label for="rl-exam">Ujian</label>
        <select name="exam" id="rl-exam">
            <?php foreach (Catalog::rooms() as $room) : ?>
                <?php $exams = Catalog::childrenOf($room->id); ?>
                <?php if ($exams !== []) : ?>
                    <optgroup label="<?php echo esc_attr($room->name); ?>">
                        <?php array_walk($exams, static fn (Category $exam) => printf(
                            '<option value="%d"%s>%s</option>',
                            $exam->id,
                            selected(FormState::old('exam'), (string) $exam->id, false),
                            esc_html($exam->name),
                        )); ?>
                    </optgroup>
                <?php endif; ?>
            <?php endforeach; ?>
            <option value="0"<?php selected(FormState::hasErrors() && FormState::old('exam') === ''); ?>>Ujian lain</option>
        </select>
    </div>
    <div class="rl-isian">
        <label for="rl-message">Tipe soal yang kamu minta</label>
        <textarea name="message" id="rl-message" rows="6" required
            minlength="<?php echo esc_attr((string) RequestForm::MIN_LENGTH); ?>" maxlength="<?php echo esc_attr((string) RequestForm::MAX_LENGTH); ?>"
            aria-describedby="rl-message-petunjuk<?php echo $error !== '' ? ' rl-message-salah' : ''; ?>"
            <?php echo $error !== '' ? 'aria-invalid="true"' : ''; ?>><?php echo esc_textarea(FormState::old('message')); ?></textarea>
        <small id="rl-message-petunjuk">Misalnya, soal pola angka dalam kotak yang memakai tiga kolom. Jangan menulis nama lengkap, nomor HP, atau nama sekolah.</small>
        <?php if ($error !== '') : ?>
            <p class="rl-salah" id="rl-message-salah"><?php echo esc_html($error); ?></p>
        <?php endif; ?>
    </div>
    <?php
    View::field(
        'reply_email',
        'Email untuk balasan (boleh dikosongkan)',
        'email',
        'Hanya dipakai untuk membalas permintaan ini. Kalau usiamu di bawah 18 tahun, pakai email orang tua atau wali.',
        ['autocomplete' => 'email', 'maxlength' => 190],
    );
    ?>
    <div class="rl-jebakan" aria-hidden="true">
        <label for="rl-website">Biarkan kosong</label>
        <input type="text" name="website" id="rl-website" tabindex="-1" autocomplete="off">
    </div>
    <button class="rl-btn" type="submit">Kirim permintaan</button>
    <p class="rl-form-kaki">
        Permintaan disimpan paling lama <?php echo esc_html((string) RequestRepository::KEEP_DAYS); ?> hari.
        <?php if ($privacy !== '') : ?>
            Lihat <a href="<?php echo esc_url($privacy); ?>">Kebijakan Privasi</a>.
        <?php endif; ?>
    </p>
</form>
