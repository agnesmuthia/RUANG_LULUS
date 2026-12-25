<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Laporan pelanggan untuk admin. Hanya membaca: hak membuka konten tetap ditentukan MembershipAccess. */
final class Subscribers
{
    public const int ENDING_DAYS = 7;
    public const int ENDED_DAYS = 30;

    private const string ACTIVE = 'e.revoked_at IS NULL AND e.starts_at <= %s AND e.ends_at > %s';

    /** Akun tim yang pernah diberi akses tidak dihitung sebagai pelanggan. */
    private const string STUDENTS = 'INNER JOIN %i m ON m.user_id = e.user_id AND m.meta_key = %s AND m.meta_value LIKE %s';

    /** Paket yang sudah diperpanjang, atau tertutup paket yang lebih tinggi, tidak dianggap habis. */
    private const string NOT_CONTINUED = 'NOT EXISTS (SELECT 1 FROM %i n WHERE n.user_id = e.user_id AND n.revoked_at IS NULL
        AND n.ends_at > e.ends_at AND n.tier >= e.tier AND n.term_id IN (0, e.term_id))';

    /**
     * Siswa dalam satu kelompok, yang paling cepat habis atau paling baru habis lebih dulu.
     *
     * @return list<int>
     */
    public static function ids(SubscriberGroup $group): array
    {
        global $wpdb;

        $table = Table::Entitlements->name();
        [$sql, $args] = match ($group) {
            SubscriberGroup::Premium, SubscriberGroup::Pro => [
                'SELECT e.user_id FROM %i e ' . self::STUDENTS . ' WHERE ' . self::ACTIVE . '
                 GROUP BY e.user_id HAVING MAX(e.tier) = %d ORDER BY MIN(e.ends_at)',
                [$table, ...self::studentArgs(), Time::now(), Time::now(), $group === SubscriberGroup::Pro ? Tier::Pro->value : Tier::Premium->value],
            ],
            SubscriberGroup::Ending => [
                'SELECT e.user_id FROM %i e ' . self::STUDENTS . ' WHERE ' . self::ACTIVE . ' AND e.ends_at <= %s AND ' . self::NOT_CONTINUED . '
                 GROUP BY e.user_id ORDER BY MIN(e.ends_at)',
                [$table, ...self::studentArgs(), Time::now(), Time::now(), Time::now('+' . self::ENDING_DAYS . ' days'), $table],
            ],
            SubscriberGroup::Ended => [
                'SELECT e.user_id FROM %i e ' . self::STUDENTS . ' WHERE e.revoked_at IS NULL AND e.ends_at BETWEEN %s AND %s AND ' . self::NOT_CONTINUED . '
                 GROUP BY e.user_id ORDER BY MAX(e.ends_at) DESC',
                [$table, ...self::studentArgs(), Time::now('-' . self::ENDED_DAYS . ' days'), Time::now(), $table],
            ],
        };

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare($sql, $args)));
    }

    /** @return array<string, int> Jumlah siswa per kelompok, dengan kunci nilai SubscriberGroup. */
    public static function counts(): array
    {
        $counts = [];

        foreach (SubscriberGroup::cases() as $group) {
            $counts[$group->value] = count(self::ids($group));
        }

        return $counts;
    }

    /**
     * Jumlah siswa per paket yang sedang berlaku. Siswa dengan dua paket dihitung di keduanya.
     *
     * @return list<object{tier: string, term_id: string, total: string}>
     */
    public static function perPackage(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT e.tier, e.term_id, COUNT(DISTINCT e.user_id) AS total FROM %i e ' . self::STUDENTS . ' WHERE ' . self::ACTIVE . '
             GROUP BY e.tier, e.term_id ORDER BY total DESC, e.tier DESC',
            [Table::Entitlements->name(), ...self::studentArgs(), Time::now(), Time::now()],
        ));
    }

    /** @return list<string> */
    private static function studentArgs(): array
    {
        global $wpdb;

        return [$wpdb->usermeta, $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like('"' . Roles::STUDENT . '"') . '%'];
    }
}
