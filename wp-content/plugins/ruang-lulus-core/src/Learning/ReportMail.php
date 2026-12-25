<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Mailer;
use WP_User;

/** Laporan mingguan lewat email setiap Senin pagi. Hanya untuk member Pro yang menyalakannya sendiri. */
final class ReportMail
{
    private const string HOOK = 'rl_weekly_report';
    private const string META = 'rl_weekly_report';
    private const string META_SENT = 'rl_weekly_report_sent';
    /** Dikirim bertahap, karena banyak hosting membatasi jumlah email per jam. */
    private const int BATCH = 40;

    public static function register(): void
    {
        add_action(self::HOOK, self::run(...));
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function isOn(int $userId): bool
    {
        return (bool) get_user_meta($userId, self::META, true);
    }

    public static function toggle(int $userId, bool $isOn): void
    {
        $isOn ? update_user_meta($userId, self::META, '1') : delete_user_meta($userId, self::META);
        // Laporan pertama datang Senin berikutnya, bukan sesaat setelah tombolnya ditekan.
        $isOn && update_user_meta($userId, self::META_SENT, self::week());
    }

    /** Berjalan setiap jam, tetapi hanya mengirim pada hari Senin mulai pukul 07.00. @return int Jumlah email yang dikirim. */
    public static function run(): int
    {
        $now = current_datetime();

        return $now->format('N') === '1' && (int) $now->format('G') >= 7 ? self::send() : 0;
    }

    public static function send(): int
    {
        $users = get_users([
            'meta_query' => [
                ['key' => self::META, 'value' => '1'],
                ['key' => self::META_SENT, 'value' => self::week(), 'compare' => '!='],
            ],
            'number' => self::BATCH,
        ]);
        $sent = 0;

        foreach ($users as $user) {
            // Ditandai lebih dulu, supaya kegagalan email tidak membuat orang yang sama dikirimi berulang kali.
            update_user_meta($user->ID, self::META_SENT, self::week());

            if ($user instanceof WP_User && MembershipAccess::displayTier($user->ID) === Tier::Pro) {
                $report = StudyReport::for($user->ID, StudyReport::weekStart(1));
                $sent += (int) Mailer::weeklyReport($user, StudyReport::period($report), StudyReport::summary($report), self::advice($report));
            }
        }

        return $sent;
    }

    /** @param array<string, mixed> $report */
    private static function advice(array $report): string
    {
        $lines = [];

        foreach ($report['exams'] as ['exam' => $exam, 'weak' => $weak]) {
            foreach ($weak as $topic) {
                $lines[] = "- {$exam->name}, {$topic['category']->name}: {$topic['percent']}%";
            }
        }

        return $lines === [] ? '' : "Materi yang bisa kamu perkuat pekan ini:\n" . implode("\n", $lines);
    }

    private static function week(): string
    {
        return StudyReport::weekStart()->format('Y-m-d');
    }
}
