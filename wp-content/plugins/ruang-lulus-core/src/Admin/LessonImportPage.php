<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\LessonImporter;

/** Halaman Materi > Impor materi. */
final class LessonImportPage
{
    public const string SLUG = 'rl-impor-materi';

    public static function render(): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>Impor Materi</h1>
            <?php Notice::show(); ?>
            <form class="card" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Pilih file</h2>
                <p>Semua materi masuk sebagai draf. Baca dan periksa dulu, lalu terbitkan dari <strong>Semua tulisan</strong>.</p>
                <input type="hidden" name="action" value="rl_lesson_import">
                <?php wp_nonce_field('rl_lesson_import'); ?>
                <p><label for="rl-file">File ZIP (paling besar <?php echo esc_html(size_format(wp_max_upload_size())); ?>)</label><br>
                    <input id="rl-file" type="file" name="file" accept=".zip" required></p>
                <p><label><input type="checkbox" name="update" value="1"> Perbarui materi yang kodenya sudah ada</label><br>
                    <small>Isi lama diganti dan statusnya kembali menjadi draf. Tanpa centang ini, materi yang sama dilewati.</small></p>
                <button class="button button-primary">Impor</button>
            </form>
            <h2>Isi ZIP</h2>
            <ul class="ul-disc">
                <li>Satu file CSV dengan kolom <code><?php echo esc_html(implode(', ', LessonImporter::COLUMNS)); ?></code>.</li>
                <li>Satu file HTML untuk setiap materi, namanya ditulis di kolom <code>file</code>.</li>
                <li>Kolom <code>akses</code> berisi <code>gratis</code> atau <code>member</code>. Pada materi gratis, isi setelah tanda <code>&lt;!--more--&gt;</code> hanya tampil untuk member. Keduanya baru berlaku bila <strong>Buka semua materi untuk semua orang</strong> dimatikan di Pengaturan.</li>
                <li>Gambar yang dipakai, dirujuk dengan nama filenya saja.</li>
                <li>kategori memakai alamat kategori, misalnya <code>osn/osn-sma</code> atau <code>asn/cpns/twk</code>.</li>
            </ul>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ManageQuestions, 'rl_lesson_import');

        $file = $_FILES['file'] ?? null;

        if (! is_array($file) || $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) {
            Notice::flash('File tidak sampai ke server. Bisa jadi ukurannya melebihi batas.', true);
        } else {
            wp_raise_memory_limit('admin');
            $result = LessonImporter::run($file['tmp_name'], isset($_POST['update']));

            $result['errors'] !== []
                ? Notice::flash('Impor berhenti. Perbaiki bagian berikut lalu impor ulang.', true, $result['errors'])
                : Notice::flash("Impor selesai: {$result['created']} materi baru, {$result['updated']} diperbarui, {$result['skipped']} dilewati.");
        }

        wp_safe_redirect(admin_url('edit.php?post_type=' . Article::NAME . '&page=' . self::SLUG));
        exit;
    }
}
