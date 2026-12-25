<?php

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Contact\ContactForm;
use RuangLulus\Core\Contact\MessageKind;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

if (($_GET['info'] ?? '') === 'terkirim' && ! FormState::hasErrors()) :
    ?>
    <div class="rl-form">
        <p class="rl-pesan" role="status">Pesanmu sudah kami terima. Terima kasih.</p>
        <p>Kami membaca semua pesan. Bila kamu mengisi email, balasannya dikirim ke sana.</p>
        <p><a href="<?php echo esc_url(Pages::url('kontak')); ?>">Kirim pesan lain</a></p>
    </div>
    <?php
    return;
endif;

// Untuk siswa yang sudah masuk, emailnya diisikan. Alamat itu tetap bisa diganti atau dikosongkan.
$account = FormState::hasErrors() ? '' : wp_get_current_user()->user_email;
$message = FormState::hasErrors() ? FormState::old('message') : ContactForm::reportOpening(sanitize_text_field(wp_unslash($_GET['soal'] ?? '')));
$privacy = get_privacy_policy_url();
$error = FormState::error('message');
$chosen = MessageKind::tryFrom(FormState::hasErrors() ? FormState::old('kind') : sanitize_key(wp_unslash($_GET['perihal'] ?? '')));
?>
<form class="rl-form" method="post" action="<?php echo esc_url(Pages::url('kontak')); ?>">
    <p>Punya keluhan, pertanyaan, atau ingin melihat contoh tipe soal tertentu? Tulis di sini. Pesannya langsung masuk ke pengembang Ruang Lulus.</p>
    <?php
    View::alert();
    View::action('kontak');
    ?>
    <fieldset class="rl-pilih">
        <legend>Kamu ingin apa?</legend>
        <div class="rl-pilih-baris">
            <?php foreach (MessageKind::cases() as $kind) : ?>
                <label>
                    <input type="radio" name="kind" value="<?php echo esc_attr($kind->value); ?>" required<?php checked($chosen === $kind); ?>>
                    <span><?php echo esc_html($kind->choice()); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php if (FormState::error('kind') !== '') : ?>
            <p class="rl-salah"><?php echo esc_html(FormState::error('kind')); ?></p>
        <?php endif; ?>
    </fieldset>
    <div class="rl-isian">
        <label for="rl-exam">Ujian terkait (bila ada)</label>
        <select name="exam" id="rl-exam">
            <option value="0">Tidak ada atau ujian lain</option>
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
        </select>
    </div>
    <div class="rl-isian">
        <label for="rl-message">Pesanmu</label>
        <textarea name="message" id="rl-message" rows="6" required
            minlength="<?php echo esc_attr((string) ContactForm::MIN_LENGTH); ?>" maxlength="<?php echo esc_attr((string) ContactForm::MAX_LENGTH); ?>"
            aria-describedby="rl-message-petunjuk<?php echo $error !== '' ? ' rl-message-salah' : ''; ?>"
            <?php echo $error !== '' ? 'aria-invalid="true"' : ''; ?>><?php echo esc_textarea($message); ?></textarea>
        <small id="rl-message-petunjuk">Untuk soal keliru, tulis bagian yang salah dan alasannya. Untuk keluhan, sebutkan halamannya dan apa yang terjadi. Untuk contoh soal, jelaskan tipenya. Jangan menulis kata sandi, nomor HP, atau nama sekolah.</small>
        <?php if ($error !== '') : ?>
            <p class="rl-salah" id="rl-message-salah"><?php echo esc_html($error); ?></p>
        <?php endif; ?>
    </div>
    <?php
    View::field(
        'reply_email',
        'Email untuk balasan (boleh dikosongkan)',
        'email',
        'Hanya dipakai untuk membalas pesan ini. Kalau usiamu di bawah 18 tahun, pakai email orang tua atau wali.',
        ['autocomplete' => 'email', 'maxlength' => 190] + ($account === '' ? [] : ['value' => $account]),
    );
    ?>
    <div class="rl-jebakan" aria-hidden="true">
        <label for="rl-website">Biarkan kosong</label>
        <input type="text" name="website" id="rl-website" tabindex="-1" autocomplete="off">
    </div>
    <button class="rl-btn" type="submit">Kirim pesan</button>
    <p class="rl-form-kaki">
        Pesan disimpan paling lama <?php echo esc_html((string) MessageRepository::KEEP_DAYS); ?> hari.
        <?php if ($privacy !== '') : ?>
            Lihat <a href="<?php echo esc_url($privacy); ?>">Kebijakan Privasi</a>.
        <?php endif; ?>
    </p>
</form>
