<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Bukti persetujuan orang tua atau wali. */
final class GuardianConsents
{
    public static function request(int $userId, string $email, string $policyVersion): void
    {
        global $wpdb;

        $wpdb->insert(Table::GuardianConsents->name(), [
            'user_id' => $userId,
            'guardian_email' => $email,
            'policy_version' => $policyVersion,
            'requested_at' => Time::now(),
        ]);
    }

    public static function approve(int $userId): void
    {
        global $wpdb;

        $wpdb->update(
            Table::GuardianConsents->name(),
            ['status' => 'approved', 'decided_at' => Time::now()],
            ['user_id' => $userId],
        );
    }

    public static function find(int $userId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d',
            Table::GuardianConsents->name(),
            $userId,
        ));
    }
}
