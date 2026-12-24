<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Sources\SourceRepository;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

final class SourcesPage
{
    private const array MESSAGES = [
        'disimpan' => 'Sumber disimpan. Periksa situsnya lalu tandai sudah diperiksa.',
        'diperiksa' => 'Sumber ditandai sudah diperiksa hari ini.',
        'ditandai' => 'Sumber ditandai perlu diperbarui.',
        'dihapus' => 'Sumber dihapus.',
        'gagal' => 'Nama dan alamat situs (diawali https://) harus diisi.',
    ];

    public static function render(): void
    {
        $message = sanitize_key(wp_unslash($_GET['pesan'] ?? ''));
        $editing = SourceRepository::find(absint($_GET['edit'] ?? 0));
        ?>
        <div class="wrap rl-admin">
            <h1>Sumber Resmi</h1>
            <p>Rujukan resmi untuk setiap kategori. Pengunjung hanya melihat sumber yang sudah diperiksa.</p>
            <?php if (isset(self::MESSAGES[$message])) : ?>
                <div class="notice notice-<?php echo $message === 'gagal' ? 'error' : 'success'; ?>">
                    <p><?php echo esc_html(self::MESSAGES[$message]); ?></p>
                </div>
            <?php endif; ?>
            <table class="widefat striped">
                <thead>
                    <tr><th>Nama</th><th>Kategori</th><th>Terakhir diperiksa</th><th>Tindakan</th></tr>
                </thead>
                <tbody>
                    <?php foreach (SourceRepository::all() as $source) : ?>
                        <?php self::row($source); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php self::form($editing); ?>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ManageSources, 'rl_source');

        $id = absint($_POST['id'] ?? 0);
        $task = sanitize_key(wp_unslash($_POST['task'] ?? ''));

        $message = match ($task) {
            'save' => self::save($id),
            'check' => self::run(SourceRepository::markChecked(...), $id, 'source_checked', 'diperiksa'),
            'flag' => self::run(SourceRepository::markNeedsUpdate(...), $id, 'source_flagged', 'ditandai'),
            'delete' => self::run(SourceRepository::delete(...), $id, 'source_deleted', 'dihapus'),
            default => '',
        };

        wp_safe_redirect(Menu::url('rl-sumber', ['pesan' => $message]));
        exit;
    }

    private static function run(callable $task, int $id, string $action, string $message): string
    {
        $task($id);
        AuditLog::record($action, 'source', $id);

        return $message;
    }

    private static function save(int $id): string
    {
        $data = [
            'term_id' => absint($_POST['term_id'] ?? 0),
            'name' => sanitize_text_field(wp_unslash($_POST['name'] ?? '')),
            'url' => sanitize_url(wp_unslash($_POST['url'] ?? ''), ['https', 'http']),
            'note' => sanitize_text_field(wp_unslash($_POST['note'] ?? '')),
        ];

        if ($data['name'] === '' || $data['url'] === '') {
            return 'gagal';
        }

        return self::run(static fn (int $id): int => SourceRepository::save($data, $id), $id, 'source_saved', 'disimpan');
    }

    private static function row(object $source): void
    {
        $needsReview = SourceRepository::needsReview($source);
        ?>
        <tr>
            <td>
                <strong><a href="<?php echo esc_url($source->url); ?>" target="_blank" rel="noreferrer"><?php echo esc_html($source->name); ?></a></strong>
                <br><small><?php echo esc_html($source->url); ?></small>
                <?php echo $source->note !== '' ? '<br>' . esc_html($source->note) : ''; ?>
            </td>
            <td><?php echo esc_html(Catalog::find((int) $source->term_id)->name ?? 'Umum'); ?></td>
            <td>
                <?php echo esc_html($source->checked_at ? Time::show($source->checked_at, 'j M Y') : 'Belum pernah'); ?>
                <?php if ($needsReview) : ?>
                    <br><span class="rl-badge"><?php echo $source->needs_update ? 'Perlu diperbarui' : 'Perlu diperiksa'; ?></span>
                <?php endif; ?>
            </td>
            <td>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="rl_source">
                    <input type="hidden" name="id" value="<?php echo esc_attr($source->id); ?>">
                    <?php wp_nonce_field('rl_source'); ?>
                    <button class="button" name="task" value="check">Sudah diperiksa</button>
                    <button class="button" name="task" value="flag">Perlu diperbarui</button>
                    <a class="button" href="<?php echo esc_url(Menu::url('rl-sumber', ['edit' => $source->id]) . '#rl-form'); ?>">Edit</a>
                    <button class="button button-link-delete" name="task" value="delete"
                        onclick="return confirm('Hapus sumber ini?')">Hapus</button>
                </form>
            </td>
        </tr>
        <?php
    }

    private static function form(?object $source): void
    {
        ?>
        <form id="rl-form" class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <h2><?php echo $source ? 'Edit sumber' : 'Tambah sumber'; ?></h2>
            <input type="hidden" name="action" value="rl_source">
            <input type="hidden" name="task" value="save">
            <input type="hidden" name="id" value="<?php echo esc_attr($source->id ?? '0'); ?>">
            <?php wp_nonce_field('rl_source'); ?>
            <p><label for="rl-name">Nama</label><br>
                <input class="regular-text" id="rl-name" name="name" type="text" required maxlength="190" value="<?php echo esc_attr($source->name ?? ''); ?>"></p>
            <p><label for="rl-url">Alamat situs</label><br>
                <input class="regular-text" id="rl-url" name="url" type="url" required maxlength="500" placeholder="https://" value="<?php echo esc_attr($source->url ?? ''); ?>"></p>
            <p><label for="rl-term">Kategori</label><br>
                <?php
                wp_dropdown_categories([
                    'taxonomy' => CategoryTaxonomy::NAME,
                    'name' => 'term_id',
                    'id' => 'rl-term',
                    'hide_empty' => false,
                    'hierarchical' => true,
                    'depth' => 2,
                    'selected' => (int) ($source->term_id ?? 0),
                    'show_option_none' => 'Umum',
                    'option_none_value' => 0,
                ]);
                ?>
            </p>
            <p><label for="rl-note">Catatan</label><br>
                <input class="regular-text" id="rl-note" name="note" type="text" maxlength="500" value="<?php echo esc_attr($source->note ?? ''); ?>"></p>
            <button class="button button-primary">Simpan sumber</button>
        </form>
        <?php
    }
}
