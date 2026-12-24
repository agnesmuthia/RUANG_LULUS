<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Satu-satunya tempat untuk menanyakan "apakah pengguna ini boleh membuka konten ini?". */
final class MembershipAccess
{
    /** Akses term_id = 0 berarti semua kategori. Akses ke CPNS otomatis mencakup TWK, TIU, dan TKP di bawahnya. */
    public static function tierFor(int $userId, int $termId): Tier
    {
        $ancestors = get_ancestors($termId, CategoryTaxonomy::NAME, 'taxonomy');

        return self::highest($userId, [0, $termId, ...$ancestors]);
    }

    public static function can(int $userId, int $termId, Tier $required): bool
    {
        return self::tierFor($userId, $termId)->covers($required);
    }

    /** Tingkat tertinggi yang dimiliki di kategori mana pun. Hanya untuk label, bukan untuk membuka konten. */
    public static function displayTier(int $userId): Tier
    {
        return self::highest($userId, null);
    }

    /** @param list<int>|null $termIds */
    private static function highest(int $userId, ?array $termIds): Tier
    {
        global $wpdb;

        if ($userId <= 0) {
            return Tier::Free;
        }

        $sql = 'SELECT MAX(tier) FROM %i
                WHERE user_id = %d AND revoked_at IS NULL AND starts_at <= %s AND ends_at > %s';
        $args = [Table::Entitlements->name(), $userId, Time::now(), Time::now()];

        if ($termIds !== null) {
            $sql .= ' AND term_id IN (' . implode(',', array_fill(0, count($termIds), '%d')) . ')';
            $args = [...$args, ...$termIds];
        }

        return Tier::tryFrom((int) $wpdb->get_var($wpdb->prepare($sql, $args))) ?? Tier::Free;
    }
}
