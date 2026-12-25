<?php

declare(strict_types=1);

namespace RuangLulus\Core\Ads;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\Settings;

/**
 * Satu-satunya tempat iklan dicetak. Paling banyak satu iklan per halaman, selalu di bawah isi materi.
 * Iklan tidak pernah tampil untuk member, siswa di bawah 18 tahun, tim, dan halaman untuk anak SD.
 */
final class AdSlot
{
    private static bool $isPrinted = false;

    public static function register(): void
    {
        // Tanda pemilik situs untuk AdSense. Dipasang sebelum iklan dinyalakan supaya situs bisa ditinjau Google.
        add_action('wp_head', static function (): void {
            $client = AdSettings::all()['client'];

            if ($client !== '' && ! Pages::isPrivate()) {
                printf('<meta name="google-adsense-account" content="%s">' . "\n", esc_attr($client));
            }
        }, 5);
    }

    /** @param Category|null $category Ujian atau bidang halaman ini. Tanpa kategori, pembacanya tidak diketahui sehingga iklan tidak tampil. */
    public static function html(?Category $category): string
    {
        // Halaman materi khusus member tidak memuat isi bagi pengunjung, jadi tidak pantas diberi iklan.
        $treatment = $category === null || LessonAccess::isMemberField($category->id) ? null : AgeTreatment::for($category);

        if (self::$isPrinted || $treatment === null) {
            return '';
        }

        if (current_user_can('edit_posts')) {
            // Tim tidak melihat iklan asli, karena klik sendiri bisa membuat akun AdSense ditutup.
            $html = AdSettings::all()['preview'] || AdSettings::isOn()
                ? '<aside class="rl-iklan is-contoh"><small>Iklan</small><p>Tempat iklan. Hanya tim yang melihat kotak ini.</p></aside>'
                : '';
        } else {
            $html = AdSettings::isOn() && self::isAudience(get_current_user_id()) ? self::unit($treatment) : '';
        }

        self::$isPrinted = $html !== '';

        return $html;
    }

    /** Pengunjung dan akun gratis berusia 18 tahun ke atas. */
    public static function isAudience(int $userId): bool
    {
        if ($userId === 0) {
            return true;
        }

        $age = Registration::age((string) get_user_meta($userId, 'rl_birth_date', true));

        return $age !== null && $age >= Settings::ADULT_AGE && MembershipAccess::displayTier($userId) === Tier::Free;
    }

    private static function unit(AgeTreatment $treatment): string
    {
        ['client' => $client, 'slot' => $slot] = AdSettings::all();

        return '<aside class="rl-iklan" aria-label="Iklan"><small>Iklan</small>'
            . sprintf(
                '<ins class="adsbygoogle" data-ad-client="%s" data-ad-slot="%s" data-ad-format="auto" data-full-width-responsive="false"%s></ins>',
                esc_attr($client),
                esc_attr($slot),
                $treatment === AgeTreatment::General ? '' : sprintf(' data-tag-for-age-treatment="%d"', $treatment->value),
            )
            . wp_get_script_tag([
                'async' => true,
                'src' => "https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={$client}",
                'crossorigin' => 'anonymous',
            ])
            // Iklan tidak dipersonalisasi: PP Tunas melarang pemrofilan anak, dan usia pengunjung tanpa akun tidak diketahui.
            . wp_get_inline_script_tag('(adsbygoogle = window.adsbygoogle || []).requestNonPersonalizedAds = 1; adsbygoogle.push({});')
            . '</aside>';
    }
}
