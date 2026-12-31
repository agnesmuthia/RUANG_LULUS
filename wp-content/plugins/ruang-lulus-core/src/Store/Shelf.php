<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Catalog\Catalog;

/** Rak E-book per ujian. Isinya ditentukan pilihan "Untuk ujian" pada tiap judul. */
final class Shelf
{
    public const string GENERAL = 'umum';

    /** Kunci alamat => [nama rak, kategori yang masuk ke rak itu]. */
    private const array SHELVES = [
        'cpns' => ['CPNS', ['asn/cpns']],
        'pppk' => ['PPPK', ['asn/pppk']],
        'tni-polri' => ['TNI/Polri', ['polri-tni']],
        'lpdp' => ['LPDP', ['scholarship/lpdp']],
        'ielts' => ['IELTS', ['bahasa/ielts-academic', 'bahasa/ielts-general-training']],
        'tka' => ['TKA', ['sekolah']],
        'utbk' => ['UTBK', ['kampus']],
        'osn' => ['OSN', ['osn']],
        'guru' => ['Guru', ['guru']],
    ];

    /** @return array<string, string> Kunci => nama, sesuai urutan menu. */
    public static function all(): array
    {
        return [...array_map(static fn (array $shelf): string => $shelf[0], self::SHELVES), self::GENERAL => 'Umum'];
    }

    public static function of(Ebook $ebook): string
    {
        $category = $ebook->category();

        if ($category === null) {
            return self::GENERAL;
        }

        $family = [$category->id, ...array_column(Catalog::ancestorsOf($category), 'id')];
        $seeded = (array) get_option('rl_seeded_categories', []);

        foreach (self::SHELVES as $key => [, $paths]) {
            if (array_any($paths, static fn (string $path): bool => in_array((int) ($seeded[$path] ?? 0), $family, true))) {
                return $key;
            }
        }

        return self::GENERAL;
    }
}
