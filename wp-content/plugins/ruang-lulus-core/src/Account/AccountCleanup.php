<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Assistant\UsageLog;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Growth\Newsletter;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Time;

/** Menghapus data yang tidak lagi diperlukan. */
final class AccountCleanup
{
    private const string HOOK = 'rl_daily_cleanup';
    private const int KEEP_INACTIVE_DAYS = 7;

    public static function register(): void
    {
        add_action(self::HOOK, self::run(...));
        add_action('deleted_user', self::deleteUserData(...));
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /** Pendaftaran yang tidak pernah diaktifkan dihapus setelah 7 hari. Akun aktif tidak pernah disentuh. */
    public static function run(): void
    {
        $expired = get_users([
            'role' => Roles::STUDENT,
            'fields' => 'ID',
            'number' => 200,
            'date_query' => [['before' => Time::now('-' . self::KEEP_INACTIVE_DAYS . ' days')]],
            'meta_query' => [[
                'key' => AccountStatus::META,
                'value' => [AccountStatus::PendingEmail->value, AccountStatus::PendingGuardian->value],
                'compare' => 'IN',
            ]],
        ]);

        foreach ($expired as $userId) {
            Registration::delete((int) $userId);
        }

        MessageRepository::purgeOld();
        UsageLog::purgeOld();
        RateLimiter::purgeExpired();
        Newsletter::purgePending();
    }

    private static function deleteUserData(int $userId): void
    {
        global $wpdb;

        OrderRepository::anonymize($userId);
        UsageLog::forgetUser($userId);

        $wpdb->query($wpdb->prepare(
            'DELETE a FROM %i a INNER JOIN %i t ON t.id = a.attempt_id WHERE t.user_id = %d',
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
        ));

        foreach ([Table::Attempts, Table::Bookmarks, Table::Experience, Table::Badges, Table::Entitlements, Table::Library, Table::GuardianConsents] as $table) {
            $wpdb->delete($table->name(), ['user_id' => $userId]);
        }
    }
}
