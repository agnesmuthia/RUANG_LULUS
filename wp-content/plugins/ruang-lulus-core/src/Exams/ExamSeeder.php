<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;

/** Menyiapkan enam draf simulasi SKD. Admin tetap harus mencocokkan angkanya dan menerbitkannya sendiri. */
final class ExamSeeder
{
    private const string OPTION = 'rl_seeded_exams';

    public static function run(): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        $terms = (array) get_option('rl_seeded_categories', []);
        // KepmenPANRB 674/2026: 110 soal dalam 100 menit, ambang umum 65, 80, dan 166.
        $sections = [['asn/cpns/twk', 30, 65], ['asn/cpns/tiu', 35, 80], ['asn/cpns/tkp', 45, 166]];

        if (! isset($terms['asn/cpns'], $terms['asn/cpns/twk'], $terms['asn/cpns/tiu'], $terms['asn/cpns/tkp'])) {
            return;
        }

        // Paket 1 gratis untuk dicoba, paket 2 sampai 6 untuk Premium. Setiap paket memakai soalnya sendiri.
        foreach (range(1, 6) as $number) {
            ExamRepository::save([
                'term_id' => $terms['asn/cpns'],
                'slug' => "simulasi-skd-cpns-2026-paket-{$number}",
                'title' => "Simulasi SKD CPNS Paket {$number}",
                'description' => 'TWK, TIU, dan TKP dalam satu sesi. Jumlah soal, waktu, dan ambang umum mengikuti KepmenPANRB Nomor 674 Tahun 2026. Soalnya latihan buatan Ruang Lulus.',
                'duration_minutes' => 100,
                'reference_year' => 2026,
                'packet' => "cpns-0{$number}",
                'min_tier' => ($number === 1 ? Tier::Free : Tier::Premium)->value,
                'status' => ExamStatus::Draft->value,
            ], array_map(static fn (array $section): array => [
                'term_id' => $terms[$section[0]],
                'question_count' => $section[1],
                'passing_score' => $section[2],
            ], $sections));
        }

        update_option(self::OPTION, 1, false);
    }
}
