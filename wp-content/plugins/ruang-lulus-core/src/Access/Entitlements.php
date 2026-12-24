<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

/** Memberi dan mencabut akses membership. Pembacaannya ada di MembershipAccess. */
final class Entitlements
{
    /** @param int $termId 0 berarti semua kategori. */
    public static function grant(int $userId, Tier $tier, int $termId, int $days, string $origin, ?int $planId = null): int
    {
        global $wpdb;

        $wpdb->insert(Table::Entitlements->name(), [
            'user_id' => $userId,
            'plan_id' => $planId,
            'tier' => $tier->value,
            'term_id' => $termId,
            'origin' => $origin,
            'starts_at' => Time::now(),
            'ends_at' => Time::now("+{$days} days"),
            'created_at' => Time::now(),
        ]);
        $id = (int) $wpdb->insert_id;
        AuditLog::record('membership_granted', 'user', $userId, "tier {$tier->value}, kategori {$termId}, {$days} hari, {$origin}");

        return $id;
    }

    /** Baris tidak dihapus supaya riwayatnya tetap bisa diperiksa. */
    public static function revoke(int $id, int $userId): void
    {
        global $wpdb;

        $revoked = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET revoked_at = %s WHERE id = %d AND user_id = %d AND revoked_at IS NULL',
            Table::Entitlements->name(),
            Time::now(),
            $id,
            $userId,
        ));

        if ($revoked) {
            AuditLog::record('membership_revoked', 'user', $userId, "akses {$id}");
        }
    }

    /** @return list<object> */
    public static function forUser(int $userId): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 20',
            Table::Entitlements->name(),
            $userId,
        ));
    }
}
