<?php

declare(strict_types=1);

namespace RuangLulus\Core\Plans;

use RuangLulus\Core\Access\Tier;

/** Harga awal. Harga yang sudah diubah lewat wp-admin tidak pernah ditimpa. */
final class PlanSeeder
{
    private const string OPTION = 'rl_seeded_plans';
    private const int VERSION = 2;

    public static function run(): void
    {
        $done = (int) get_option(self::OPTION);

        if ($done >= self::VERSION) {
            return;
        }

        if ($done === 0) {
            PlanRepository::create('premium-bulanan', 'Premium bulanan', Tier::Premium, 30, 35_000);
            PlanRepository::create('premium-tahunan', 'Premium tahunan', Tier::Premium, 365, 99_000);
            PlanRepository::create('pro-bulanan', 'Pro bulanan', Tier::Pro, 30, 59_000);
            PlanRepository::create('pro-tahunan', 'Pro tahunan', Tier::Pro, 365, 149_000);
        } else {
            // Harga tahunan baru, 25 Desember 2026. Harga yang sudah diubah pengelola tidak disentuh.
            PlanRepository::replaceDefaultPrice('premium-tahunan', 350_000, 99_000);
            PlanRepository::replaceDefaultPrice('pro-tahunan', 590_000, 149_000);
        }

        update_option(self::OPTION, self::VERSION, false);
    }
}
