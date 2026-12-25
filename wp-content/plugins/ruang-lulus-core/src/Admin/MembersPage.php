<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Subscribers;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\AccountStatus;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;
use WP_User;

final class MembersPage
{
    public static function render(): void
    {
        $member = Capability::ManageSettings->allowed() ? self::student(absint($_GET['akses'] ?? 0)) : null;

        if ($member !== null) {
            self::access($member);

            return;
        }

        $table = new MembersTable();
        $table->prepare_items();
        ?>
        <div class="wrap rl-admin">
            <h1>Siswa</h1>
            <p>Data ini bersifat pribadi. Jangan membagikannya di luar tim.</p>
            <p>
                <?php
                printf(
                    'Begitu masa paket habis, akun otomatis kembali menjadi Free Member. Riwayat dan nilainya tetap tersimpan. Akan habis berarti dalam %d hari ke depan, Sudah habis berarti dalam %d hari terakhir.',
                    (int) Subscribers::ENDING_DAYS,
                    (int) Subscribers::ENDED_DAYS,
                );
                ?>
            </p>
            <?php if (isset($_GET['pesan'])) : ?>
                <div class="notice notice-<?php echo $_GET['pesan'] === 'terkirim' ? 'success' : 'error'; ?>">
                    <p><?php echo $_GET['pesan'] === 'terkirim' ? 'Email aktivasi dikirim ulang.' : 'Email gagal dikirim. Periksa pengaturan SMTP.'; ?></p>
                </div>
            <?php endif; ?>
            <?php $table->views(); ?>
            <form method="get">
                <input type="hidden" name="page" value="rl-anggota">
                <?php foreach (['paket', 'status'] as $filter) : ?>
                    <?php if (isset($_GET[$filter])) : ?>
                        <input type="hidden" name="<?php echo esc_attr($filter); ?>" value="<?php echo esc_attr(sanitize_key(wp_unslash($_GET[$filter]))); ?>">
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php
                $table->search_box('Cari nama atau email', 'rl-anggota');
                $table->display();
                ?>
            </form>
        </div>
        <?php
    }

    public static function grant(): void
    {
        $userId = absint($_POST['user'] ?? 0);
        Menu::authorize(Capability::ManageSettings, "rl_access_{$userId}");

        $tier = Tier::tryFrom(absint($_POST['tier'] ?? 0)) ?? Tier::Free;
        $termId = absint($_POST['term_id'] ?? 0);
        $days = min(3650, absint($_POST['days'] ?? 0));

        if (
            self::student($userId) !== null && $tier !== Tier::Free && $days > 0
            && ($termId === 0 || term_exists($termId, CategoryTaxonomy::NAME))
        ) {
            Entitlements::grant($userId, $tier, $termId, $days, 'admin');
            Notice::flash("Akses {$tier->label()} diberikan untuk {$days} hari.");
        } else {
            Notice::flash('Akses belum diberikan. Periksa isiannya.', true);
        }

        wp_safe_redirect(Menu::url('rl-anggota', ['akses' => $userId]));
        exit;
    }

    public static function revoke(): void
    {
        $userId = absint($_POST['user'] ?? 0);
        Menu::authorize(Capability::ManageSettings, "rl_access_{$userId}");

        Entitlements::revoke(absint($_POST['id'] ?? 0), $userId);
        Notice::flash('Akses dicabut.');
        wp_safe_redirect(Menu::url('rl-anggota', ['akses' => $userId]));
        exit;
    }

    private static function student(int $id): ?WP_User
    {
        $user = $id > 0 ? get_userdata($id) : false;

        return $user instanceof WP_User && in_array(Roles::STUDENT, $user->roles, true) ? $user : null;
    }

    private static function access(WP_User $user): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>Membership <?php echo esc_html($user->display_name); ?></h1>
            <?php Notice::show(); ?>
            <p><a href="<?php echo esc_url(Menu::url('rl-anggota')); ?>">Kembali ke daftar siswa</a></p>
            <table class="widefat striped">
                <thead><tr><th>Tingkat</th><th>Kategori</th><th>Berlaku</th><th>Asal</th><th></th></tr></thead>
                <tbody>
                    <?php $entitlements = Entitlements::forUser($user->ID); ?>
                    <?php if ($entitlements === []) : ?>
                        <tr><td colspan="5">Belum pernah punya akses berbayar.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($entitlements as $row) : ?>
                        <tr>
                            <td><?php echo esc_html(Tier::from((int) $row->tier)->label()); ?></td>
                            <td><?php echo esc_html((int) $row->term_id === 0 ? 'Semua kategori' : get_term((int) $row->term_id)->name ?? 'Kategori terhapus'); ?></td>
                            <td><?php echo esc_html(Time::show($row->starts_at, 'j M Y') . ' sampai ' . Time::show($row->ends_at, 'j M Y')); ?></td>
                            <td><?php echo esc_html($row->origin); ?></td>
                            <td>
                                <?php if ($row->revoked_at !== null) : ?>
                                    Dicabut
                                <?php elseif ($row->ends_at <= Time::now()) : ?>
                                    Berakhir
                                <?php else : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <input type="hidden" name="action" value="rl_revoke">
                                        <input type="hidden" name="user" value="<?php echo esc_attr((string) $user->ID); ?>">
                                        <input type="hidden" name="id" value="<?php echo esc_attr($row->id); ?>">
                                        <?php wp_nonce_field("rl_access_{$user->ID}"); ?>
                                        <button class="button-link-delete">Cabut</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Beri akses</h2>
                <p>Untuk uji coba, hadiah, atau perbaikan. Pembelian mandiri oleh siswa dibuat di Phase 3.</p>
                <input type="hidden" name="action" value="rl_grant">
                <input type="hidden" name="user" value="<?php echo esc_attr((string) $user->ID); ?>">
                <?php wp_nonce_field("rl_access_{$user->ID}"); ?>
                <p><label for="rl-tier">Tingkat</label><br>
                    <select id="rl-tier" name="tier">
                        <option value="1">Premium Member</option>
                        <option value="2">Pro Member</option>
                    </select></p>
                <p><label for="rl-term">Kategori</label><br>
                    <?php
                    wp_dropdown_categories([
                        'taxonomy' => CategoryTaxonomy::NAME,
                        'name' => 'term_id',
                        'id' => 'rl-term',
                        'hide_empty' => false,
                        'hierarchical' => true,
                        'depth' => 2,
                        'show_option_none' => 'Semua kategori',
                        'option_none_value' => 0,
                    ]);
                    ?></p>
                <p><label for="rl-days">Lama (hari)</label><br>
                    <input id="rl-days" name="days" type="number" min="1" max="3650" value="30" required></p>
                <button class="button button-primary">Beri akses</button>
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
