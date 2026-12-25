<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Contact\ContactForm;
use RuangLulus\Core\Contact\MessageKind;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Support\Time;

/** Permintaan contoh soal, keluhan, dan pertanyaan. Tetap lengkap walau email gagal terkirim. */
final class MessagesPage
{
    public static function render(): void
    {
        $messages = MessageRepository::latest();
        ?>
        <div class="wrap rl-admin">
            <h1>Pesan Masuk</h1>
            <?php Notice::show(); ?>
            <p>
                Setiap pesan juga dikirim ke <strong><?php echo esc_html(ContactForm::recipient()); ?></strong>.
                <?php if (Capability::ManageSettings->allowed()) : ?>
                    <a href="<?php echo esc_url(Menu::url('rl-pengaturan')); ?>">Ganti alamat</a>
                <?php endif; ?>
            </p>
            <p>Pesan terhapus otomatis setelah <?php echo esc_html((string) MessageRepository::KEEP_DAYS); ?> hari.</p>
            <?php if ($messages === []) : ?>
                <p>Belum ada pesan.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Pesan</th><th>Perihal</th><th>Masuk</th><th>Tindakan</th></tr></thead>
                    <tbody><?php array_walk($messages, static fn (object $message) => self::row($message)); ?></tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ViewMembers, 'rl_message');

        $id = absint($_POST['id'] ?? 0);

        match (sanitize_key(wp_unslash($_POST['task'] ?? ''))) {
            'done' => [MessageRepository::setDone($id, true), Notice::flash('Pesan ditandai selesai.')],
            'reopen' => [MessageRepository::setDone($id, false), Notice::flash('Pesan dibuka lagi.')],
            'delete' => [MessageRepository::delete($id), Notice::flash('Pesan dihapus.')],
            default => null,
        };

        wp_safe_redirect(Menu::url('rl-pesan'));
        exit;
    }

    private static function row(object $message): void
    {
        $kind = MessageKind::tryFrom($message->kind) ?? MessageKind::Other;
        $exam = Catalog::find((int) $message->term_id)->name ?? '';
        $isDone = $message->done_at !== null;
        $code = Capability::ManageQuestions->allowed() ? ContactForm::reportedCode($message->message) : '';
        ?>
        <tr>
            <td>
                <?php echo nl2br(esc_html($message->message)); ?>
                <?php if ($code !== '') : ?>
                    <br><a href="<?php echo esc_url(Menu::url('rl-soal', ['s' => $code])); ?>">Buka soal ini</a>
                <?php endif; ?>
                <br><small>
                    <?php if ($message->reply_email !== '') : ?>
                        Balas ke <a href="<?php echo esc_url('mailto:' . $message->reply_email . '?subject=' . rawurlencode('Balasan dari Ruang Lulus: ' . $kind->label())); ?>"><?php echo esc_html($message->reply_email); ?></a>
                    <?php else : ?>
                        Tanpa email balasan
                    <?php endif; ?>
                </small>
            </td>
            <td>
                <strong><?php echo esc_html($kind->label()); ?></strong>
                <?php echo $exam !== '' ? '<br>' . esc_html($exam) : ''; ?>
            </td>
            <td>
                <?php echo esc_html(Time::show($message->created_at, 'j M Y H.i')); ?>
                <?php echo $message->is_emailed ? '' : '<br><span class="rl-badge">Email tidak terkirim</span>'; ?>
                <?php echo $isDone ? '<br>Selesai' : ''; ?>
            </td>
            <td>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="rl_message">
                    <input type="hidden" name="id" value="<?php echo esc_attr($message->id); ?>">
                    <?php wp_nonce_field('rl_message'); ?>
                    <button class="button" name="task" value="<?php echo $isDone ? 'reopen' : 'done'; ?>"><?php echo $isDone ? 'Buka lagi' : 'Tandai selesai'; ?></button>
                    <button class="button button-link-delete" name="task" value="delete" onclick="return confirm('Hapus pesan ini?')">Hapus</button>
                </form>
            </td>
        </tr>
        <?php
    }
}
