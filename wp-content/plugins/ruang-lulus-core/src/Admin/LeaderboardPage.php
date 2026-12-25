<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Rewards\Leaderboard;
use RuangLulus\Core\Support\AuditLog;

/** Mengawasi papan peringkat pekan ini. Nama asli hanya terlihat di sini, tidak di situs. */
final class LeaderboardPage
{
    public const string SLUG = 'rl-peringkat';

    public static function register(): void
    {
        add_action('admin_post_rl_peringkat', self::toggle(...));
    }

    public static function render(): void
    {
        $rows = Leaderboard::week(withHidden: true, limit: 100);
        ?>
        <div class="wrap rl-admin">
            <h1>Papan Peringkat</h1>
            <?php Notice::show(); ?>
            <p>Hanya berisi member yang memilih ikut. Di situs mereka tampil dengan nama samaran, dan hanya 20 teratas. Untuk menutup papan ini bagi semua orang, buka <a href="<?php echo esc_url(Menu::url('rl-pengaturan')); ?>">Pengaturan</a>.</p>
            <table class="widefat striped">
                <thead><tr><th>Posisi</th><th>Nama samaran</th><th>Akun</th><th>XP pekan ini</th><th>Level</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php if ($rows === []) : ?>
                        <tr><td colspan="7">Belum ada member yang ikut dan mengumpulkan XP pekan ini.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $row->rank); ?></td>
                            <td><strong><?php echo esc_html($row->alias); ?></strong></td>
                            <td><?php echo esc_html(get_userdata($row->user_id)->display_name ?? ''); ?></td>
                            <td><?php echo esc_html(number_format_i18n($row->points)); ?></td>
                            <td><?php echo esc_html((string) Experience::level(Experience::total($row->user_id))['level']); ?></td>
                            <td><?php echo $row->is_hidden ? 'Disembunyikan' : 'Tampil'; ?></td>
                            <td>
                                <?php if (Capability::SupportMembers->allowed()) : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <input type="hidden" name="action" value="rl_peringkat">
                                        <input type="hidden" name="akun" value="<?php echo esc_attr((string) $row->user_id); ?>">
                                        <input type="hidden" name="sembunyi" value="<?php echo $row->is_hidden ? '0' : '1'; ?>">
                                        <?php wp_nonce_field('rl_peringkat'); ?>
                                        <button class="button"><?php echo $row->is_hidden ? 'Tampilkan lagi' : 'Sembunyikan'; ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public static function toggle(): void
    {
        Menu::authorize(Capability::SupportMembers, 'rl_peringkat');

        $userId = absint($_POST['akun'] ?? 0);
        $isHidden = ($_POST['sembunyi'] ?? '') === '1';

        if (get_userdata($userId) !== false) {
            Leaderboard::setHidden($userId, $isHidden);
            AuditLog::record($isHidden ? 'board_hidden' : 'board_shown', 'user', $userId);
            Notice::flash($isHidden ? 'Member ini tidak tampil lagi di papan. XP-nya tetap tersimpan.' : 'Member ini tampil lagi di papan.');
        }

        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }
}
