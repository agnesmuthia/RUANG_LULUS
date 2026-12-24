<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Support\Settings;

/** Menu "RUANG LULUS" di wp-admin. Setiap submenu punya izin sendiri. */
final class Menu
{
    public const string SLUG = 'ruang-lulus';

    public static function register(): void
    {
        add_action('admin_menu', self::addPages(...));
        add_filter('parent_file', self::highlightCategories(...));
        add_action('admin_enqueue_scripts', self::styles(...));
        add_action('admin_init', static function (): void {
            register_setting('rl_settings', Settings::OPTION, [
                'type' => 'array',
                'sanitize_callback' => Settings::sanitize(...),
            ]);
        });
        // Tanpa filter ini hanya pemilik izin manage_options yang bisa menyimpan pengaturan.
        add_filter('option_page_capability_rl_settings', static fn (): string => Capability::ManageSettings->value);

        add_action('admin_post_rl_apply_setup', SetupChecklist::apply(...));
        add_action('admin_post_rl_source', SourcesPage::handle(...));
        add_action('admin_post_rl_resend', MembersPage::resend(...));
    }

    public static function url(string $page = self::SLUG, array $query = []): string
    {
        return add_query_arg(['page' => $page, ...$query], admin_url('admin.php'));
    }

    /** Menghentikan permintaan bila izin atau nonce tidak cocok. */
    public static function authorize(Capability $capability, string $nonceAction): void
    {
        if (! $capability->allowed()) {
            wp_die('Kamu tidak punya izin untuk tindakan ini.', 403);
        }

        check_admin_referer($nonceAction);
    }

    private static function addPages(): void
    {
        $view = Capability::ViewDashboard->value;

        add_menu_page('RUANG LULUS', 'RUANG LULUS', $view, self::SLUG, OverviewPage::render(...), 'dashicons-welcome-learn-more', 3);

        // Ringkasan memakai callback menu utama. Mengisinya lagi di sini membuat halaman tercetak dua kali.
        $pages = [
            [self::SLUG, 'Ringkasan', $view, null],
            ['edit-tags.php?taxonomy=' . CategoryTaxonomy::NAME, 'Kategori Ujian', Capability::ManageCategories->value, null],
            ['rl-sumber', 'Sumber Resmi', Capability::ManageSources->value, SourcesPage::render(...)],
            ['rl-anggota', 'Siswa', Capability::ViewMembers->value, MembersPage::render(...)],
            ['rl-pengaturan', 'Pengaturan', Capability::ManageSettings->value, SettingsPage::render(...)],
        ];

        foreach ($pages as [$slug, $title, $capability, $callback]) {
            add_submenu_page(self::SLUG, $title, $title, $capability, $slug, $callback ?? '');
        }
    }

    private static function highlightCategories(string $parent): string
    {
        return get_current_screen()?->taxonomy === CategoryTaxonomy::NAME ? self::SLUG : $parent;
    }

    private static function styles(string $hook): void
    {
        if (str_contains($hook, self::SLUG) || str_contains($hook, '_rl-')) {
            wp_enqueue_style(
                'rl-admin',
                plugins_url('assets/admin.css', RL_CORE_FILE),
                [],
                (string) filemtime(RL_CORE_DIR . '/assets/admin.css'),
            );
        }
    }
}
