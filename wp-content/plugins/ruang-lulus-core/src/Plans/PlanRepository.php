<?php

declare(strict_types=1);

namespace RuangLulus\Core\Plans;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

final class PlanRepository
{
    /** @return list<Plan> Urut dari Premium ke Pro, lalu dari masa aktif terpendek. */
    public static function all(): array
    {
        global $wpdb;

        return array_map(Plan::fromRow(...), $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i ORDER BY tier, duration_days, id',
            Table::Plans->name(),
        )));
    }

    /** Harga yang ditulis di kartu: bulanan saja. Lamanya dipilih di halaman pemesanan. @return list<Plan> */
    public static function headline(Tier $tier): array
    {
        $plans = self::shown($tier);

        return array_values(array_filter($plans, static fn (Plan $plan): bool => $plan->days === 30)) ?: array_slice($plans, 0, 1);
    }

    /** @return list<Plan> Hanya yang ditampilkan kepada pengunjung. */
    public static function shown(Tier $tier): array
    {
        return array_values(array_filter(self::all(), static fn (Plan $plan): bool => $plan->isActive && $plan->tier === $tier));
    }

    public static function create(string $slug, string $name, Tier $tier, int $days, int $price): void
    {
        global $wpdb;

        $wpdb->insert(Table::Plans->name(), [
            'slug' => $slug,
            'name' => $name,
            'tier' => $tier->value,
            'duration_days' => $days,
            'price' => $price,
            // Premium berlaku untuk satu ujian pilihan siswa. Pro berlaku untuk semuanya.
            'is_all_access' => $tier->coversAllExams() ? 1 : 0,
            'is_active' => 1,
            'created_at' => Time::now(),
            'updated_at' => Time::now(),
        ]);
    }

    /** Hanya mengganti harga yang masih sama dengan bawaan lama dan tanpa harga diskon. */
    public static function replaceDefaultPrice(string $slug, int $from, int $to): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET price = %d, updated_at = %s WHERE slug = %s AND price = %d AND sale_price IS NULL',
            Table::Plans->name(),
            $to,
            Time::now(),
            $slug,
            $from,
        ));
    }

    public static function update(int $id, int $price, ?int $salePrice, bool $isActive): void
    {
        global $wpdb;

        $wpdb->update(Table::Plans->name(), [
            'price' => $price,
            'sale_price' => $salePrice,
            'is_active' => $isActive ? 1 : 0,
            'updated_at' => Time::now(),
        ], ['id' => $id]);
    }
}
