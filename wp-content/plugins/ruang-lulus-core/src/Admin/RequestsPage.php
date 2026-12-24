<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Requests\RequestForm;
use RuangLulus\Core\Requests\RequestRepository;
use RuangLulus\Core\Support\Time;

/** Daftar permintaan contoh soal. Tetap lengkap walau email gagal terkirim. */
final class RequestsPage
{
    public static function render(): void
    {
        $requests = RequestRepository::latest();
        ?>
        <div class="wrap rl-admin">
            <h1>Permintaan Soal</h1>
            <?php Notice::show(); ?>
            <p>
                Setiap permintaan juga dikirim ke <strong><?php echo esc_html(RequestForm::recipient()); ?></strong>.
                <?php if (Capability::ManageSettings->allowed()) : ?>
                    <a href="<?php echo esc_url(Menu::url('rl-pengaturan')); ?>">Ganti alamat</a>
                <?php endif; ?>
            </p>
            <p>Permintaan terhapus otomatis setelah <?php echo esc_html((string) RequestRepository::KEEP_DAYS); ?> hari.</p>
            <?php if ($requests === []) : ?>
                <p>Belum ada permintaan.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Permintaan</th><th>Ujian</th><th>Masuk</th><th>Tindakan</th></tr></thead>
                    <tbody><?php array_walk($requests, static fn (object $request) => self::row($request)); ?></tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ViewMembers, 'rl_request');

        $id = absint($_POST['id'] ?? 0);

        match (sanitize_key(wp_unslash($_POST['task'] ?? ''))) {
            'done' => [RequestRepository::setDone($id, true), Notice::flash('Permintaan ditandai selesai.')],
            'reopen' => [RequestRepository::setDone($id, false), Notice::flash('Permintaan dibuka lagi.')],
            'delete' => [RequestRepository::delete($id), Notice::flash('Permintaan dihapus.')],
            default => null,
        };

        wp_safe_redirect(Menu::url('rl-permintaan'));
        exit;
    }

    private static function row(object $request): void
    {
        $exam = Catalog::find((int) $request->term_id)->name ?? 'Ujian lain';
        $isDone = $request->done_at !== null;
        ?>
        <tr>
            <td>
                <?php echo nl2br(esc_html($request->message)); ?>
                <br><small>
                    <?php if ($request->reply_email !== '') : ?>
                        Balas ke <a href="<?php echo esc_url('mailto:' . $request->reply_email . '?subject=' . rawurlencode("Contoh soal {$exam} dari Ruang Lulus")); ?>"><?php echo esc_html($request->reply_email); ?></a>
                    <?php else : ?>
                        Tanpa email balasan
                    <?php endif; ?>
                </small>
            </td>
            <td><?php echo esc_html($exam); ?></td>
            <td>
                <?php echo esc_html(Time::show($request->created_at, 'j M Y H.i')); ?>
                <?php echo $request->is_emailed ? '' : '<br><span class="rl-badge">Email tidak terkirim</span>'; ?>
                <?php echo $isDone ? '<br>Selesai' : ''; ?>
            </td>
            <td>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="rl_request">
                    <input type="hidden" name="id" value="<?php echo esc_attr($request->id); ?>">
                    <?php wp_nonce_field('rl_request'); ?>
                    <button class="button" name="task" value="<?php echo $isDone ? 'reopen' : 'done'; ?>"><?php echo $isDone ? 'Buka lagi' : 'Tandai selesai'; ?></button>
                    <button class="button button-link-delete" name="task" value="delete" onclick="return confirm('Hapus permintaan ini?')">Hapus</button>
                </form>
            </td>
        </tr>
        <?php
    }
}
