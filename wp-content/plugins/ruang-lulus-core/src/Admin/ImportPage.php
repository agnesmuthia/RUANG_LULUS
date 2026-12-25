<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImporter;

final class ImportPage
{
    public static function render(): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>Impor Soal</h1>
            <?php Notice::show(); ?>
            <form class="card" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Pilih file</h2>
                <p>Pakai CSV untuk soal tanpa gambar, atau ZIP berisi satu CSV beserta gambar dan rekamannya. Soal masuk dengan status Menunggu tinjauan, lalu kamu periksa satu per satu.</p>
                <input type="hidden" name="action" value="rl_question_import">
                <?php wp_nonce_field('rl_question_import'); ?>
                <p><label for="rl-file">File CSV atau ZIP (paling besar <?php echo esc_html(size_format(wp_max_upload_size())); ?>)</label><br>
                    <input id="rl-file" type="file" name="file" accept=".csv,.zip" required></p>
                <p><label><input type="checkbox" name="update" value="1"> Perbarui soal yang kodenya sudah ada</label><br>
                    <small>Tanpa centang ini, soal dengan kode yang sama dilewati.</small></p>
                <button class="button button-primary">Impor</button>
            </form>
            <h2>Susunan kolom</h2>
            <p>Baris pertama berisi nama kolom. Cara termudah: <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=rl_question_template'), 'rl_question_template')); ?>">unduh contoh kosong</a>, lalu isi di Excel atau Google Sheets.</p>
            <p><code><?php echo esc_html(implode(', ', QuestionCsv::columns())); ?></code></p>
            <ul class="ul-disc">
                <li>kategori memakai alamat kategori, misalnya <code>asn/cpns/twk</code> atau <code>osn/osn-sma</code>.</li>
                <li>level diisi beginner, intermediate, advanced, atau expert.</li>
                <li>tipe diisi <code>pilihan</code> (boleh kosong), <code>kompleks</code> untuk jawaban benar lebih dari satu, <code>benar_salah</code> untuk pernyataan benar atau salah, atau <code>isian</code>.</li>
                <li>Untuk <code>kompleks</code> dan <code>benar_salah</code>, isi skor yang sama pada semua pilihan yang benar dan 0 pada yang salah. Nilainya didapat bila semuanya tepat.</li>
                <li>audio berisi nama file MP3, M4A, atau OGG di dalam ZIP, paling besar 10 MB. Beberapa soal boleh memakai rekaman yang sama.</li>
                <li>ZIP boleh memuat <code>simulasi.csv</code> berisi susunan paketnya. Simulasinya langsung dibuat sebagai draf.</li>
                <li>Bila ada satu baris yang salah, tidak ada soal yang masuk. Perbaiki lalu impor ulang.</li>
            </ul>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ManageQuestions, 'rl_question_import');

        $file = $_FILES['file'] ?? null;
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

        if (! is_array($file) || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) {
            Notice::flash('File tidak sampai ke server. Bisa jadi ukurannya melebihi batas.', true);
        } elseif (! in_array($extension, ['csv', 'zip'], true)) {
            Notice::flash('Pilih file .csv atau .zip.', true);
        } else {
            wp_raise_memory_limit('admin');
            // Satu file bisa berisi dua ribu soal, dan batas bawaan PHP biasanya 30 detik.
            set_time_limit(300);
            $result = QuestionImporter::run($file['tmp_name'], $extension === 'zip', isset($_POST['update']));

            $result['errors'] !== []
                ? Notice::flash('Belum ada soal yang masuk. Perbaiki bagian berikut lalu impor ulang.', true, $result['errors'])
                : Notice::flash("Impor selesai: {$result['created']} soal baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati." . ($result['exams'] > 0 ? " {$result['exams']} draf simulasi disiapkan." : ''));
        }

        wp_safe_redirect(Menu::url('rl-impor'));
        exit;
    }

    public static function template(): void
    {
        Menu::authorize(Capability::ManageQuestions, 'rl_question_template');
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="contoh-bank-soal.csv"');
        echo QuestionCsv::export([]);
        exit;
    }
}
