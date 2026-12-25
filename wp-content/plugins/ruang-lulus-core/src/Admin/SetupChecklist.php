<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Settings;

/** Daftar periksa kesiapan situs yang tampil di halaman Ringkasan. */
final class SetupChecklist
{
    /** Pengaturan WordPress yang disarankan. Hanya diterapkan bila admin menekan tombolnya. */
    private const array RECOMMENDED = [
        'permalink_structure' => ['/%postname%/', 'Alamat halaman yang mudah dibaca'],
        'timezone_string' => ['Asia/Jakarta', 'Zona waktu WIB'],
        'default_comment_status' => ['closed', 'Komentar artikel ditutup'],
        'users_can_register' => ['0', 'Pendaftaran bawaan WordPress ditutup karena RUANG LULUS punya formulir sendiri'],
    ];

    /** @return list<array{label: string, done: bool, help: string, url: string}> */
    public static function items(): array
    {
        $privacyId = (int) get_option('wp_page_for_privacy_policy');

        return [
            [
                'label' => 'Kebijakan Privasi sudah diterbitkan',
                'done' => get_privacy_policy_url() !== '',
                'help' => 'Lengkapi bagian dalam kurung siku. Pendaftaran terkunci sampai halaman ini terbit.',
                'url' => (string) get_edit_post_link($privacyId, 'raw'),
            ],
            [
                'label' => 'Syarat Layanan sudah diterbitkan',
                'done' => Registration::termsUrl() !== '',
                'help' => 'Pendaftaran terkunci sampai halaman ini terbit.',
                'url' => (string) get_edit_post_link(Pages::id('syarat-layanan'), 'raw'),
            ],
            [
                'label' => 'Email bantuan sudah diisi',
                'done' => Settings::get('contact_email') !== '',
                'help' => 'Tampil di kaki situs dan di setiap email.',
                'url' => Menu::url('rl-pengaturan'),
            ],
            [
                'label' => 'Situs memakai HTTPS',
                'done' => wp_is_using_https(),
                'help' => 'Aktifkan SSL di panel hosting. Di komputer sendiri bagian ini boleh diabaikan.',
                'url' => admin_url('site-health.php'),
            ],
            [
                'label' => 'Editor file di wp-admin ditutup',
                'done' => defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT,
                'help' => "Tambahkan define('DISALLOW_FILE_EDIT', true); ke wp-config.php di hosting, supaya kode tidak bisa diubah lewat wp-admin.",
                'url' => admin_url('site-health.php'),
            ],
            [
                'label' => 'Google boleh mengindeks situs',
                'done' => (bool) get_option('blog_public'),
                'help' => 'Aktifkan saat situs siap diluncurkan.',
                'url' => admin_url('options-reading.php'),
            ],
            [
                'label' => 'Situs terdaftar di Google Search Console',
                'done' => Settings::get('google_verification') !== '',
                'help' => 'Setelah situs online, daftarkan di search.google.com/search-console, tempel kodenya di Pengaturan, lalu kirim alamat ' . home_url('/wp-sitemap.xml') . '.',
                'url' => Menu::url('rl-pengaturan'),
            ],
            ...self::unopenedCategories(),
        ];
    }

    /**
     * Kategori yang soalnya sudah terbit tetapi statusnya belum "Sudah dibuka" tidak muncul di Google.
     *
     * @return array<int, string> Nama kategori menurut ID-nya.
     */
    public static function closedCategories(): array
    {
        $closed = [];

        foreach (PracticeCatalog::groups() as ['category' => $category, 'exam' => $exam]) {
            foreach (array_filter([$exam, $category]) as $step) {
                if ($step->status !== CategoryStatus::Open) {
                    $closed[$step->id] = $step->name;
                }
            }
        }

        return $closed;
    }

    /** @return list<array{label: string, done: bool, help: string, url: string}> */
    private static function unopenedCategories(): array
    {
        $closed = self::closedCategories();

        return $closed === [] ? [] : [[
            'label' => 'Kategori yang soalnya terbit sudah dibuka',
            'done' => false,
            'help' => 'Tandanya masih "Disiapkan" dan halamannya belum masuk Google: ' . implode(', ', $closed) . '.',
            'url' => admin_url('edit-tags.php?taxonomy=' . CategoryTaxonomy::NAME),
        ]];
    }

    /** @return list<string> Penjelasan pengaturan yang masih berbeda dari saran. */
    public static function pendingRecommendations(): array
    {
        $pending = [];

        foreach (self::RECOMMENDED as $option => [$value, $label]) {
            if ((string) get_option($option) !== $value) {
                $pending[] = $label;
            }
        }

        return $pending;
    }

    public static function openCategories(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_open_categories');

        foreach (array_keys(self::closedCategories()) as $id) {
            update_term_meta($id, CategoryTaxonomy::META_STATUS, CategoryStatus::Open->value);
        }

        Catalog::forget();
        AuditLog::record('categories_opened');
        wp_safe_redirect(Menu::url(query: ['pesan' => 'dibuka']));
        exit;
    }

    public static function apply(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_apply_setup');

        foreach (self::RECOMMENDED as $option => [$value]) {
            update_option($option, $value);
        }

        // WP_Rewrite sudah membaca nilai lama di awal permintaan ini.
        $GLOBALS['wp_rewrite']->set_permalink_structure(self::RECOMMENDED['permalink_structure'][0]);
        flush_rewrite_rules();
        AuditLog::record('setup_applied');
        wp_safe_redirect(Menu::url(query: ['pesan' => 'diterapkan']));
        exit;
    }
}
