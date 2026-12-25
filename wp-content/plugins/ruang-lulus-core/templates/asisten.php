<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Assistant\AssistantApi;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

['state' => $state, 'minAge' => $minAge, 'left' => $left, 'tier' => $tier, 'exams' => $exams] = $data;
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'asisten']); ?>

    <?php if ($state === 'tutup') : ?>
        <p class="rl-pesan">Asisten belajar belum dibuka.</p>
    <?php elseif ($state === 'usia') : ?>
        <p class="rl-pesan">Asisten belajar tersedia untuk usia <?php echo esc_html((string) $minAge); ?> tahun ke atas. Pembahasan soal dan materi tetap bisa kamu buka seperti biasa.</p>
    <?php elseif ($state === 'paket') : ?>
        <?php echo View::render('ajakan-paket', ['tier' => $tier, 'title' => 'Asisten belajar AI', 'termId' => 0, 'points' => [
            'Minta penjelasan yang lebih mudah untuk soal yang sudah kamu kerjakan',
            'Cari tahu kenapa jawabanmu keliru, lalu coba soal serupa',
            'Berlatih wawancara beasiswa dan mendapat umpan balik esai',
        ]]); ?>
    <?php else : ?>
        <div class="rl-asisten-catatan">
            <p>Jawaban di sini dibuat AI dan bisa keliru. Periksa lagi angka, aturan, dan tanggalnya di sumber resmi.</p>
            <p>Tulisanmu dikirim ke penyedia AI dan tidak kami simpan. Jangan menulis nama lengkap, alamat, nomor telepon, atau nomor identitas.</p>
            <p><strong><span data-sisa><?php echo esc_html((string) $left); ?></span> pertanyaan tersisa hari ini</strong></p>
        </div>
        <noscript><p class="rl-pesan">Asisten memerlukan JavaScript. Nyalakan dulu di browsermu.</p></noscript>

        <section class="rl-belajar-bagian">
            <h2>Tentang satu soal</h2>
            <p>Buka pembahasan soalnya di Riwayat atau Soal tersimpan. Tombol asistennya ada di bawah pembahasan.</p>
        </section>

        <?php if ($exams !== []) : ?>
            <section class="rl-belajar-bagian">
                <h2>Materi yang sebaiknya kamu pelajari</h2>
                <form class="rl-asisten-form" data-rl-asisten data-bantuan="materi">
                    <label for="rl-asisten-ujian">Ujian</label>
                    <select id="rl-asisten-ujian" name="ujian">
                        <?php foreach ($exams as $exam) : ?>
                            <option value="<?php echo esc_attr((string) $exam->id); ?>"><?php echo esc_html($exam->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="rl-btn">Minta saran</button>
                    <div class="rl-asisten-jawab" data-jawab role="status"></div>
                </form>
            </section>
        <?php endif; ?>

        <section class="rl-belajar-bagian">
            <h2>Latihan wawancara beasiswa</h2>
            <form class="rl-asisten-form" data-rl-asisten data-bantuan="wawancara">
                <label for="rl-asisten-tanya">Pertanyaan</label>
                <select id="rl-asisten-tanya" name="topik">
                    <?php foreach (AssistantApi::INTERVIEW_QUESTIONS as $question) : ?>
                        <option><?php echo esc_html($question); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="rl-asisten-tanya" data-tanya></p>
                <label for="rl-asisten-jawaban">Jawabanmu</label>
                <textarea id="rl-asisten-jawaban" name="tulisan" rows="7" required minlength="<?php echo esc_attr((string) AssistantApi::MIN_TEXT); ?>" maxlength="<?php echo esc_attr((string) AssistantApi::MAX_TEXT); ?>"></textarea>
                <button class="rl-btn">Minta umpan balik</button>
                <div class="rl-asisten-jawab" data-jawab role="status"></div>
            </form>
        </section>

        <section class="rl-belajar-bagian">
            <h2>Umpan balik esai</h2>
            <form class="rl-asisten-form" data-rl-asisten data-bantuan="esai">
                <label for="rl-asisten-topik">Topik atau pertanyaan esai</label>
                <input id="rl-asisten-topik" name="topik" maxlength="<?php echo esc_attr((string) AssistantApi::MAX_TOPIC); ?>">
                <label for="rl-asisten-esai">Esaimu</label>
                <textarea id="rl-asisten-esai" name="tulisan" rows="12" required minlength="<?php echo esc_attr((string) AssistantApi::MIN_TEXT); ?>" maxlength="<?php echo esc_attr((string) AssistantApi::MAX_TEXT); ?>"></textarea>
                <button class="rl-btn">Minta umpan balik</button>
                <div class="rl-asisten-jawab" data-jawab role="status"></div>
            </form>
        </section>
    <?php endif; ?>
</div>
