<?php

declare(strict_types=1);

namespace RuangLulus\Core\Plans;

use RuangLulus\Core\Access\Tier;

/** Harga awal. Sesudah dibuat, harganya hanya berubah lewat wp-admin. */
final class PlanSeeder
{
    private const string OPTION = 'rl_seeded_plans';

    public static function run(): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        PlanRepository::create('premium-bulanan', 'Premium bulanan', Tier::Premium, 30, 35_000);
        PlanRepository::create('premium-tahunan', 'Premium tahunan', Tier::Premium, 365, 350_000);
        PlanRepository::create('pro-bulanan', 'Pro bulanan', Tier::Pro, 30, 59_000);
        PlanRepository::create('pro-tahunan', 'Pro tahunan', Tier::Pro, 365, 590_000);
        update_option(self::OPTION, 1, false);
    }
}
