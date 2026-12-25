<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

use RuangLulus\Core\Catalog\Catalog;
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

    /** Seperti grant(), tetapi sisa masa aktif paket yang sama tidak hangus: hari baru ditambahkan di belakangnya. */
    public static function extend(int $userId, Tier $tier, int $termId, int $days, string $origin, ?int $planId = null): int
    {
        $same = array_find(
            self::activeFor($userId),
            static fn (object $row): bool => (int) $row->term_id === $termId && (int) $row->tier === $tier->value,
        );

        return self::grant($userId, $tier, $termId, $days + ($same === null ? 0 : self::daysLeft($same)), $origin, $planId);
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

    /**
     * Akses yang sedang berlaku, satu baris per kategori: tingkat tertinggi dengan masa aktif terpanjang.
     *
     * @return list<object>
     */
    public static function activeFor(int $userId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d AND revoked_at IS NULL AND starts_at <= %s AND ends_at > %s ORDER BY tier DESC, ends_at DESC',
            Table::Entitlements->name(),
            $userId,
            Time::now(),
            Time::now(),
        ));

        // array_column menyimpan baris terakhir untuk kunci yang sama, jadi urutannya dibalik dulu.
        return array_reverse(array_values(array_column(array_reverse($rows), null, 'term_id')));
    }

    /** Akses terakhir yang habis masanya dalam 30 hari ini, untuk mengingatkan siswa. */
    public static function lastEndedFor(int $userId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d AND revoked_at IS NULL AND ends_at BETWEEN %s AND %s ORDER BY ends_at DESC LIMIT 1',
            Table::Entitlements->name(),
            $userId,
            Time::now('-30 days'),
            Time::now(),
        ));
    }

    /** Nama paket untuk admin, misalnya "Premium CPNS" atau "Pro semua ujian". */
    public static function packageName(object $row): string
    {
        $exam = (int) $row->term_id === 0 ? 'semua ujian' : (Catalog::find((int) $row->term_id)->name ?? 'kategori tersembunyi');

        return Tier::from((int) $row->tier)->name . " {$exam}";
    }

    /** Sisa hari dibulatkan ke atas, jadi hari terakhir tetap terbaca 1 hari. */
    public static function daysLeft(object $row): int
    {
        return (int) ceil((strtotime("{$row->ends_at} UTC") - time()) / DAY_IN_SECONDS);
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
