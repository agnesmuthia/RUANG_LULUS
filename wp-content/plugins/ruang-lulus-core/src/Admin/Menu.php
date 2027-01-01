<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\SubscriberGroup;
use RuangLulus\Core\Access\Subscribers;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Payments\OrderRepository;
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
        add_action('admin_post_rl_open_categories', SetupChecklist::openCategories(...));
        add_action('admin_post_rl_source', SourcesPage::handle(...));
        add_action('admin_post_rl_resend', MembersPage::resend(...));
        add_action('admin_post_rl_grant', MembersPage::grant(...));
        add_action('admin_post_rl_revoke', MembersPage::revoke(...));
        add_action('admin_post_rl_question_save', QuestionsPage::save(...));
        add_action('admin_post_rl_question_review', ReviewPage::handle(...));
        add_action('admin_post_rl_packet_publish', ReviewPage::publishPacket(...));
        add_action('admin_post_rl_question_import', ImportPage::handle(...));
        add_action('admin_post_rl_question_template', ImportPage::template(...));
        add_action('admin_post_rl_lesson_import', LessonImportPage::handle(...));
        add_action('admin_post_rl_plans', PlansPage::save(...));
        add_action('admin_post_rl_message', MessagesPage::handle(...));
        add_action('admin_post_rl_exam_save', ExamsPage::save(...));
        add_action('admin_post_rl_exam_publish', ExamsPage::publish(...));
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
            [GrowthPage::SLUG, 'SEO Harian', Capability::ManageSettings->value, GrowthPage::render(...)],
            [VisitorsPage::SLUG, 'Tumbuhkan pengunjung', Capability::ManageSettings->value, VisitorsPage::render(...)],
            ['edit-tags.php?taxonomy=' . CategoryTaxonomy::NAME, 'Kategori Ujian', Capability::ManageCategories->value, null],
            ['rl-soal', 'Bank Soal', Capability::ManageQuestions->value, QuestionsPage::render(...)],
            ['rl-tinjau', 'Tinjau Soal', Capability::ManageQuestions->value, ReviewPage::render(...)],
            ['rl-impor', 'Impor Soal', Capability::ManageQuestions->value, ImportPage::render(...)],
            ['rl-simulasi', 'Simulasi', Capability::ManageQuestions->value, ExamsPage::render(...)],
            ['rl-sumber', 'Sumber Resmi', Capability::ManageSources->value, SourcesPage::render(...)],
            ['rl-anggota', 'Akun Member', Capability::ViewMembers->value, MembersPage::render(...)],
            ['rl-paket', 'Paket Langganan', Capability::ManageSettings->value, PlansPage::render(...)],
            [LeaderboardPage::SLUG, 'Papan Peringkat', Capability::ViewMembers->value, LeaderboardPage::render(...)],
            [AssistantPage::SLUG, 'Asisten AI', Capability::ManageSettings->value, AssistantPage::render(...)],
            [VouchersPage::SLUG, 'Voucher', Capability::ManageSettings->value, VouchersPage::render(...)],
            [EbooksPage::SLUG, 'E-book', Capability::ManageSettings->value, EbooksPage::render(...)],
            [PaymentsPage::SLUG, 'Pembayaran', Capability::ManageSettings->value, PaymentsPage::render(...)],
            [CampaignsPage::SLUG, 'Hasil Iklan', Capability::ManageSettings->value, CampaignsPage::render(...)],
            [BusinessPage::SLUG, 'Simulasi Bisnis', Capability::ManageSettings->value, BusinessPage::render(...)],
            [AdsPage::SLUG, 'Iklan AdSense', Capability::ManageSettings->value, AdsPage::render(...)],
            ['rl-pesan', 'Pesan Masuk', Capability::ViewMembers->value, MessagesPage::render(...)],
            ['rl-pengaturan', 'Pengaturan', Capability::ManageSettings->value, SettingsPage::render(...)],
        ];

        add_submenu_page('edit.php?post_type=' . Article::NAME, 'Impor Materi', 'Impor materi', Capability::ManageQuestions->value, LessonImportPage::SLUG, LessonImportPage::render(...));

        // Angka merah bawaan WordPress: pesan yang belum ditangani, paket yang akan habis, dan pembayaran yang belum diperiksa.
        $waiting = Capability::ViewMembers->allowed()
            ? ['rl-pesan' => MessageRepository::countOpen(), 'rl-anggota' => count(Subscribers::ids(SubscriberGroup::Ending)), PaymentsPage::SLUG => OrderRepository::countClaimed()]
            : [];

        foreach ($pages as [$slug, $title, $capability, $callback]) {
            $count = $waiting[$slug] ?? 0;
            $label = $count > 0 ? $title . ' <span class="awaiting-mod">' . number_format_i18n($count) . '</span>' : $title;
            $hook = add_submenu_page(self::SLUG, $title, $label, $capability, $slug, $callback ?? '');

            if ($slug === 'rl-soal' && $hook !== false) {
                add_action("load-{$hook}", QuestionsPage::load(...));
            }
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

        if (str_ends_with($hook, '_rl-soal') && isset($_GET['tampil'])) {
            wp_enqueue_media();
            wp_enqueue_script(
                'rl-admin-soal',
                plugins_url('assets/admin-soal.js', RL_CORE_FILE),
                ['media-editor'],
                (string) filemtime(RL_CORE_DIR . '/assets/admin-soal.js'),
                ['in_footer' => true],
            );
        }
    }
}
