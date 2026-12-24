<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;

/** Menyiapkan draf simulasi. Admin tetap harus mencocokkan angkanya dan menerbitkannya sendiri. */
final class ExamSeeder
{
    /** Isinya nomor kumpulan terakhir yang sudah dibuat, jadi paket baru bisa ditambah tanpa mengulang yang lama. */
    private const string OPTION = 'rl_seeded_exams';

    public static function run(): void
    {
        $done = (int) get_option(self::OPTION, 0);

        foreach ([1 => self::civilService(...), 2 => self::olympiad(...), 3 => static fn (array $terms): bool => self::civilService($terms, 7, 30)] as $number => $create) {
            if ($number > $done && $create((array) get_option('rl_seeded_categories', []))) {
                update_option(self::OPTION, $number, false);
            }
        }
    }

    /**
     * Paket 1 gratis, paket 2 sampai 10 untuk Premium, paket 11 sampai 30 khusus Pro. Setiap paket memakai soalnya sendiri.
     *
     * @param array<string, int> $terms
     */
    private static function civilService(array $terms, int $first = 1, int $last = 6): bool
    {
        // KepmenPANRB 674/2026: 110 soal dalam 100 menit, ambang umum 65, 80, dan 166.
        $sections = [['asn/cpns/twk', 30, 65], ['asn/cpns/tiu', 35, 80], ['asn/cpns/tkp', 45, 166]];

        if (! isset($terms['asn/cpns'], $terms['asn/cpns/twk'], $terms['asn/cpns/tiu'], $terms['asn/cpns/tkp'])) {
            return false;
        }

        foreach (range($first, $last) as $number) {
            ExamRepository::save([
                'term_id' => $terms['asn/cpns'],
                'slug' => "simulasi-skd-cpns-2026-paket-{$number}",
                'title' => "Simulasi SKD CPNS Paket {$number}",
                'description' => 'TWK, TIU, dan TKP dalam satu sesi. Jumlah soal, waktu, dan ambang umum mengikuti KepmenPANRB Nomor 674 Tahun 2026. Soalnya latihan buatan Ruang Lulus.',
                'duration_minutes' => 100,
                'reference_year' => 2026,
                'packet' => sprintf('cpns-%02d', $number),
                'min_tier' => (match (true) {
                    $number === 1 => Tier::Free,
                    $number <= 10 => Tier::Premium,
                    default => Tier::Pro,
                })->value,
                'status' => ExamStatus::Draft->value,
            ], array_map(static fn (array $section): array => [
                'term_id' => $terms[$section[0]],
                'question_count' => $section[1],
                'passing_score' => $section[2],
            ], $sections));
        }

        return true;
    }

    /** @param array<string, int> $terms */
    private static function olympiad(array $terms): bool
    {
        if (! isset($terms['osn/osn-sma/osn-k'], $terms['osn/osn-sma/informatika'])) {
            return false;
        }

        // Naskah OSN-K Informatika 2026: 40 soal dalam 150 menit. Dua puluh soal pertama gratis, sisanya untuk member.
        ExamRepository::save([
            'term_id' => $terms['osn/osn-sma/osn-k'],
            'slug' => 'simulasi-osn-k-informatika-sma-paket-1',
            'title' => 'OSN-K Informatika SMA Paket 1',
            'description' => 'Jumlah soal dan waktunya mengikuti naskah OSN-K Informatika 2026. Penilaian latihan: benar 1, salah atau kosong 0.',
            'duration_minutes' => 150,
            'reference_year' => 2026,
            'packet' => 'osn-sma-informatika-k-01',
            'min_tier' => Tier::Free->value,
            'free_questions' => 20,
            // Beberapa soal memakai satu cerita, jadi urutannya tetap.
            'shuffle_questions' => 0,
            'status' => ExamStatus::Draft->value,
        ], [['term_id' => $terms['osn/osn-sma/informatika'], 'question_count' => 40, 'passing_score' => null]]);

        return true;
    }
}
