<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Account\AccountStatus;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Support\AuditLog;
use WP_User;

final class MembersPage
{
    public static function render(): void
    {
        $table = new MembersTable();
        $table->prepare_items();
        ?>
        <div class="wrap rl-admin">
            <h1>Siswa</h1>
            <p>Data ini bersifat pribadi. Jangan membagikannya di luar tim.</p>
            <?php if (isset($_GET['pesan'])) : ?>
                <div class="notice notice-<?php echo $_GET['pesan'] === 'terkirim' ? 'success' : 'error'; ?>">
                    <p><?php echo $_GET['pesan'] === 'terkirim' ? 'Email aktivasi dikirim ulang.' : 'Email gagal dikirim. Periksa pengaturan SMTP.'; ?></p>
                </div>
            <?php endif; ?>
            <?php $table->views(); ?>
            <form method="get">
                <input type="hidden" name="page" value="rl-anggota">
                <?php
                $table->search_box('Cari nama atau email', 'rl-anggota');
                $table->display();
                ?>
            </form>
        </div>
        <?php
    }

    public static function resend(): void
    {
        $user = get_userdata(absint($_GET['user'] ?? 0));

        Menu::authorize(Capability::SupportMembers, 'rl_resend_' . ($user->ID ?? 0));

        $sent = $user instanceof WP_User
            && in_array(Roles::STUDENT, $user->roles, true)
            && AccountStatus::of($user->ID) !== AccountStatus::Active
            && Registration::resend($user);

        if ($sent) {
            AuditLog::record('activation_resent', 'user', $user->ID);
        }

        wp_safe_redirect(Menu::url('rl-anggota', ['pesan' => $sent ? 'terkirim' : 'gagal']));
        exit;
    }
}
