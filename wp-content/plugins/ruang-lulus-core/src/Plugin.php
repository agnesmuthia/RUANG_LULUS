<?php

declare(strict_types=1);

namespace RuangLulus\Core;

use RuangLulus\Core\Access\AdminAccess;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Account\AccountCleanup;
use RuangLulus\Core\Account\AccountForms;
use RuangLulus\Core\Account\LoginGuard;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Account\UsernameApi;
use RuangLulus\Core\Account\PrivacyTools;
use RuangLulus\Core\Admin\AdsPage;
use RuangLulus\Core\Admin\AssistantPage;
use RuangLulus\Core\Admin\BusinessPage;
use RuangLulus\Core\Admin\CampaignsPage;
use RuangLulus\Core\Admin\EbooksPage;
use RuangLulus\Core\Admin\GrowthPage;
use RuangLulus\Core\Admin\ArticleWriterPage;
use RuangLulus\Core\Admin\LeaderboardPage;
use RuangLulus\Core\Admin\Menu;
use RuangLulus\Core\Admin\PaymentsPage;
use RuangLulus\Core\Admin\VisitorsPage;
use RuangLulus\Core\Admin\VouchersPage;
use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Assistant\AssistantApi;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Catalog\CatalogSeeder;
use RuangLulus\Core\Catalog\CategoryFields;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Schema;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Exams\AttemptCron;
use RuangLulus\Core\Exams\CategoryOpening;
use RuangLulus\Core\Exams\ExamSeeder;
use RuangLulus\Core\Exams\QuickTryApi;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\LearningPages;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\RewardPages;
use RuangLulus\Core\Front\RootFiles;
use RuangLulus\Core\Front\Seo;
use RuangLulus\Core\Front\Shortcodes;
use RuangLulus\Core\Growth\ArticleExtras;
use RuangLulus\Core\Growth\DailyRun;
use RuangLulus\Core\Growth\NewContent;
use RuangLulus\Core\Growth\Newsletter;
use RuangLulus\Core\Growth\Traffic;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\ArticleSeeder;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Learning\ReportMail;
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Contact\ContactForm;
use RuangLulus\Core\Payments\CheckoutForms;
use RuangLulus\Core\Payments\Midtrans;
use RuangLulus\Core\Plans\PlanSeeder;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Sources\SourceSeeder;
use RuangLulus\Core\Store\Download;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Support\Hardening;
use RuangLulus\Core\Support\Numbers;

/** Titik masuk plugin: menyalakan setiap modul dan menyiapkan data awal. */
final class Plugin
{
    public static function boot(): void
    {
        CategoryTaxonomy::register();
        Catalog::register();
        Article::register();
        LessonAccess::register();
        CategorySeo::register();
        CatalogApi::register();
        UsernameApi::register();
        LoginGuard::register();
        Registration::watchPasswordReset();
        Hardening::register();
        Numbers::register();
        AdminAccess::register();
        AccountForms::register();
        AccountCleanup::register();
        PrivacyTools::register();
        Pages::register();
        Shortcodes::register();
        CivilGuide::register();
        ExamForms::register();
        LearningPages::register();
        ReportMail::register();
        Experience::register();
        RewardPages::register();
        AssistantApi::register();
        ContactForm::register();
        CheckoutForms::register();
        Midtrans::register();
        EbookType::register();
        Download::register();
        Seo::register();
        AttemptApi::register();
        QuickTryApi::register();
        AttemptCron::register();
        DailyRun::register();
        AdSlot::register();
        Attribution::register();
        RootFiles::register();
        Traffic::register();
        NewContent::register();
        Newsletter::register();
        ArticleExtras::register();

        if (is_admin()) {
            CategoryFields::register();
            Menu::register();
            PaymentsPage::register();
            EbooksPage::register();
            VouchersPage::register();
            LeaderboardPage::register();
            AssistantPage::register();
            GrowthPage::register();
            AdsPage::register();
            CampaignsPage::register();
            BusinessPage::register();
            ArticleWriterPage::register();
            VisitorsPage::register();
        }

        // File plugin bisa diperbarui tanpa aktivasi ulang, jadi versinya dicek di sini.
        add_action('init', static function (): void {
            if (Schema::isOutdated()) {
                self::install();
                // Alamat baru seperti /pojok-ilmu/ baru dikenali setelah aturannya disusun ulang.
                flush_rewrite_rules();
            }
        }, 20);
    }

    public static function activate(): void
    {
        CategoryTaxonomy::registerTaxonomy();
        Article::registerTypes();
        EbookType::registerType();
        self::install();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        AccountCleanup::unschedule();
        AttemptCron::unschedule();
        ReportMail::unschedule();
        DailyRun::unschedule();
        NewContent::unschedule();
        Newsletter::unschedule();
        flush_rewrite_rules();
        // Data tidak dihapus. Menonaktifkan plugin tidak boleh menghilangkan data siswa.
    }

    /** Aman dijalankan berkali-kali: hanya menambah yang belum ada. */
    private static function install(): void
    {
        Schema::migrate();
        Roles::install();
        CatalogSeeder::run();
        SourceSeeder::run();
        Pages::install();
        ExamSeeder::run();
        CategoryOpening::catchUp();
        PlanSeeder::run();
        ArticleSeeder::run();
        JobLessons::organize();
        AccountCleanup::schedule();
        AttemptCron::schedule();
        ReportMail::schedule();
        DailyRun::schedule();
    }
}
