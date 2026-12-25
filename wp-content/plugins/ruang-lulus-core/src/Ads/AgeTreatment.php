<?php

declare(strict_types=1);

namespace RuangLulus\Core\Ads;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;

/** Pembaca yang dituju halaman. Angkanya adalah nilai data-tag-for-age-treatment milik AdSense. */
enum AgeTreatment: int
{
    case General = 0;
    case Child = 1;
    case Teen = 2;

    /** Halaman untuk anak SD tidak menampilkan iklan sama sekali. */
    private const array WITHOUT_ADS = ['osn/osn-sd', 'sekolah/tka-sd'];
    private const array CHILD = ['osn/osn-smp', 'sekolah/tka-smp'];
    private const array TEEN = ['osn', 'sekolah', 'kampus', 'polri-tni'];

    /** @return self|null null berarti tanpa iklan. */
    public static function for(Category $category): ?self
    {
        $path = array_column([...Catalog::ancestorsOf($category), $category], 'id');
        $seeded = (array) get_option('rl_seeded_categories', []);
        $isUnder = static fn (array $keys): bool => array_any($keys, static fn (string $key): bool => in_array((int) ($seeded[$key] ?? 0), $path, true));

        return match (true) {
            $isUnder(self::WITHOUT_ADS) => null,
            $isUnder(self::CHILD) => self::Child,
            $isUnder(self::TEEN) => self::Teen,
            default => self::General,
        };
    }
}
