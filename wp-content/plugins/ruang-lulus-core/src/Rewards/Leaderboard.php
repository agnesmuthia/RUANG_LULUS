<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/**
 * Papan XP pekan ini. Hanya berisi siswa yang memilih ikut, memakai nama samaran buatan sistem.
 * Nama asli, foto, dan email tidak pernah ikut diambil di sini.
 */
final class Leaderboard
{
    public const int SIZE = 20;

    /** Isinya nama samaran. Tidak ada meta ini berarti tidak ikut. */
    public const string ALIAS_META = 'rl_board_alias';

    public const string HIDDEN_META = 'rl_board_hidden';

    private const array ANIMALS = ['Elang', 'Rusa', 'Penyu', 'Kancil', 'Merak', 'Paus', 'Badak', 'Gajah', 'Macan', 'Kakak Tua', 'Komodo', 'Anoa', 'Tarsius', 'Maleo', 'Jalak', 'Orka'];

    private const array TRAITS = ['Tekun', 'Teliti', 'Tangguh', 'Ceria', 'Sabar', 'Gigih', 'Cermat', 'Berani', 'Rajin', 'Tenang', 'Lincah', 'Mantap'];

    public static function isOpen(): bool
    {
        return (bool) Settings::get('leaderboard_open');
    }

    /** Tim bisa melihat kunci soal, jadi tidak ikut bersaing dengan siswa. */
    public static function canJoin(int $userId): bool
    {
        return ! user_can($userId, Capability::ManageQuestions->value);
    }

    public static function alias(int $userId): string
    {
        return (string) get_user_meta($userId, self::ALIAS_META, true);
    }

    /** Ikut, atau mengganti nama samaran bila sudah ikut. */
    public static function join(int $userId): void
    {
        do {
            $alias = self::ANIMALS[array_rand(self::ANIMALS)] . ' ' . self::TRAITS[array_rand(self::TRAITS)] . ' ' . random_int(10, 999);
        } while (get_users(['meta_key' => self::ALIAS_META, 'meta_value' => $alias, 'fields' => 'ID', 'number' => 1]) !== []);

        update_user_meta($userId, self::ALIAS_META, $alias);
    }

    public static function leave(int $userId): void
    {
        delete_user_meta($userId, self::ALIAS_META);
    }

    public static function setHidden(int $userId, bool $isHidden): void
    {
        $isHidden ? update_user_meta($userId, self::HIDDEN_META, '1') : delete_user_meta($userId, self::HIDDEN_META);
    }

    /**
     * @param Tier $board Free untuk papan umum, Pro untuk papan khusus member Pro.
     * @return list<object{user_id: int, alias: string, avatar: string, points: int, rank: int, is_hidden: bool}>
     */
    public static function week(Tier $board = Tier::Free, bool $withHidden = false, int $limit = self::SIZE): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.user_id, s.points, a.meta_value AS alias, h.umeta_id IS NOT NULL AS is_hidden, RANK() OVER (ORDER BY s.points DESC) AS position
             FROM (SELECT user_id, SUM(points) AS points, MAX(earned_at) AS last_at FROM %i WHERE earned_at >= %s GROUP BY user_id HAVING points > 0) s
             INNER JOIN %i a ON a.user_id = s.user_id AND a.meta_key = %s
             LEFT JOIN %i h ON h.user_id = s.user_id AND h.meta_key = %s
             WHERE (%d = 1 OR h.umeta_id IS NULL) AND (%d = 0 OR EXISTS (
                SELECT 1 FROM %i e WHERE e.user_id = s.user_id AND e.tier >= %d AND e.revoked_at IS NULL AND e.starts_at <= %s AND e.ends_at > %s))
             ORDER BY s.points DESC, s.last_at, s.user_id LIMIT %d",
            Table::Experience->name(),
            Time::startOfWeek(),
            $wpdb->usermeta,
            self::ALIAS_META,
            $wpdb->usermeta,
            self::HIDDEN_META,
            (int) $withHidden,
            $board->value,
            Table::Entitlements->name(),
            $board->value,
            Time::now(),
            Time::now(),
            $limit,
        ));

        cache_users(array_map(intval(...), array_column($rows, 'user_id')));

        return array_map(static fn (object $row): object => (object) [
            'user_id' => (int) $row->user_id,
            'alias' => $row->alias,
            'avatar' => Avatar::of((int) $row->user_id),
            'points' => (int) $row->points,
            'rank' => (int) $row->position,
            'is_hidden' => (bool) $row->is_hidden,
        ], $rows);
    }
}
