<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Account\AccountForms;
use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Support\Settings;

/** Menghubungkan shortcode di halaman WordPress dengan file di folder templates/. */
final class Shortcodes
{
    public static function register(): void
    {
        add_shortcode('rl_daftar', static fn (): string
            => View::render(Registration::isOpen() ? 'daftar' : 'daftar-tutup'));
        add_shortcode('rl_masuk', static fn (): string => View::render('masuk'));
        add_shortcode('rl_verifikasi', self::verification(...));
        add_shortcode('rl_dasbor', self::dashboard(...));
        add_shortcode('rl_profil', self::profile(...));
    }

    private static function verification(): string
    {
        $purpose = ActivationToken::tryFrom(sanitize_key(wp_unslash($_GET['untuk'] ?? '')));
        $user = $purpose ? AccountForms::userFromToken($purpose) : null;

        return View::render('verifikasi', [
            'purpose' => $purpose,
            'user' => $user,
            'info' => sanitize_key(wp_unslash($_GET['info'] ?? '')),
            'token' => sanitize_text_field(wp_unslash($_GET['token'] ?? '')),
        ]);
    }

    private static function dashboard(): string
    {
        $user = wp_get_current_user();

        if (! $user->exists()) {
            return '';
        }

        return View::render('dasbor', [
            'user' => $user,
            'tier' => MembershipAccess::displayTier($user->ID),
            'targets' => Profile::targets($user->ID),
            'goal' => Profile::dailyGoal($user->ID),
            'today' => StudentStats::answeredToday($user->ID),
            'totals' => StudentStats::totals($user->ID),
            'attempts' => StudentStats::recentAttempts($user->ID),
            'tryouts' => StudentStats::upcomingTryouts(),
            'announcement' => Settings::get('announcement'),
        ]);
    }

    private static function profile(): string
    {
        $user = wp_get_current_user();

        if (! $user->exists()) {
            return '';
        }

        return View::render('profil', [
            'user' => $user,
            'targets' => Profile::targets($user->ID),
            'goal' => Profile::dailyGoal($user->ID),
            'saved' => ($_GET['info'] ?? '') === 'tersimpan',
        ]);
    }
}
