<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

use RuangLulus\Core\Front\Pages;
use WP_User;

/** Siswa memakai dasbor siswa, bukan wp-admin. */
final class AdminAccess
{
    public static function register(): void
    {
        add_action('admin_init', self::redirectStudents(...));
        add_filter('get_role_list', self::showPackage(...), 10, 2);
        add_filter('show_admin_bar', static fn (bool $show): bool => $show && self::mayUseAdmin(wp_get_current_user()));
        add_filter(
            'wp_is_application_passwords_available_for_user',
            static fn (bool $available, WP_User $user): bool => $available && self::mayUseAdmin($user),
            10,
            2,
        );
    }

    /**
     * Kolom Role di menu Users menampilkan paket yang sedang aktif: Gratis, Premium, atau Pro.
     * Paketnya dibaca dari masa aktif, jadi langsung kembali ke Gratis begitu habis.
     *
     * @param array<string, string> $roles
     * @return array<string, string>
     */
    private static function showPackage(array $roles, WP_User $user): array
    {
        return isset($roles[Roles::STUDENT]) ? [...$roles, Roles::STUDENT => MembershipAccess::displayTier($user->ID)->label()] : $roles;
    }

    public static function mayUseAdmin(WP_User $user): bool
    {
        return $user->has_cap(Capability::ViewDashboard->value) || $user->has_cap('edit_posts');
    }

    private static function redirectStudents(): void
    {
        // admin-ajax.php dan admin-post.php juga melewati admin_init, tetapi memeriksa izinnya sendiri.
        $isEndpoint = wp_doing_ajax() || ($GLOBALS['pagenow'] ?? '') === 'admin-post.php';

        if (! $isEndpoint && is_user_logged_in() && ! self::mayUseAdmin(wp_get_current_user())) {
            wp_safe_redirect(Pages::url('dasbor'));
            exit;
        }
    }
}
