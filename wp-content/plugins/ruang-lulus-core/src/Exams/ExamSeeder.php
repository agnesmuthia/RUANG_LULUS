<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use WP_Term;

/** Menyiapkan draf simulasi. Admin tetap harus mencocokkan angkanya dan menerbitkannya sendiri. */
final class ExamSeeder
{
    /** Isinya nomor kumpulan terakhir yang sudah dibuat, jadi paket baru bisa ditambah tanpa mengulang yang lama. */
    private const string OPTION = 'rl_seeded_exams';

    /** KepmenPANRB 674/2026: 100 soal dalam 90 menit. Jabatan yang dominan hitungan memakai 80 soal, dan bisa diubah per simulasi di wp-admin. */
    private const int JOB_QUESTIONS = 100;

    public static function run(): void
    {
        $done = (int) get_option(self::OPTION, 0);

        $steps = [
            1 => self::civilService(...),
            2 => self::olympiad(...),
            3 => static fn (array $terms): bool => self::civilService($terms, 7, 30),
            4 => self::extendTo55(...),
            5 => self::teachers(...),
            6 => self::contractService(...),
            7 => self::extendContractTo35(...),
        ];

        foreach ($steps as $number => $create) {
            if ($number > $done && $create((array) get_option('rl_seeded_categories', []))) {
                update_option(self::OPTION, $number, false);
            }
        }
    }

    /**
     * Paket 1 gratis, paket 2 sampai 30 untuk Premium, paket 31 sampai 55 khusus Pro. Setiap paket memakai soalnya sendiri.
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
                    $number <= 30 => Tier::Premium,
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

    /** Sejak versi 0.9.0 Premium mencakup sampai paket 30 dan Pro sampai paket 55. @param array<string, int> $terms */
    private static function extendTo55(array $terms): bool
    {
        if (! self::civilService($terms, 31, 55)) {
            return false;
        }

        ExamRepository::lowerTier(array_map(static fn (int $number): string => sprintf('cpns-%02d', $number), range(11, 30)), Tier::Pro, Tier::Premium);

        return true;
    }

    /**
     * Satu draf untuk setiap mata pelajaran SKB guru, dengan penanda paket seperti skb-guru-fisika-01.
     *
     * @param array<string, int> $terms
     */
    private static function teachers(array $terms): bool
    {
        $root = 'asn/cpns/skb/guru/';

        if (! isset($terms["{$root}pedagogik"])) {
            return false;
        }

        foreach ($terms as $key => $termId) {
            $subject = str_starts_with($key, $root) ? substr($key, strlen($root)) : '';
            $term = get_term($termId, CategoryTaxonomy::NAME);

            // Pedagogik menyatu di setiap paket mata pelajaran, jadi tidak punya paket sendiri.
            if ($subject === '' || $subject === 'pedagogik' || str_contains($subject, '/') || ! $term instanceof WP_Term) {
                continue;
            }

            $name = wp_specialchars_decode($term->name);
            ExamRepository::save([
                'term_id' => $termId,
                'slug' => "simulasi-skb-guru-{$subject}-2026-paket-1",
                'title' => "Simulasi SKB Guru {$name} Paket 1",
                'description' => 'Pedagogik dan materi mata pelajaran dalam satu sesi. Jumlah soal dan waktunya mengikuti KepmenPANRB Nomor 674 Tahun 2026. Soalnya latihan buatan Ruang Lulus.',
                'duration_minutes' => 90,
                'reference_year' => 2026,
                'packet' => "skb-guru-{$subject}-01",
                'min_tier' => Tier::Premium->value,
                'status' => ExamStatus::Draft->value,
            ], [['term_id' => $termId, 'question_count' => self::JOB_QUESTIONS, 'passing_score' => null]]);
        }

        return true;
    }

    /**
     * PPPK dinilai berdasarkan peringkat, jadi tidak ada ambang batas.
     *
     * @param array<string, int> $terms
     */
    private static function contractService(array $terms): bool
    {
        $root = 'asn/pppk';
        $parts = ['teknis' => "{$root}/kompetensi-teknis", 'manajerial' => "{$root}/kompetensi-manajerial", 'sosial' => "{$root}/kompetensi-sosial-kultural", 'wawancara' => "{$root}/wawancara"];

        if (array_diff([$root, ...array_values($parts)], array_keys($terms)) !== []) {
            return false;
        }

        $section = static fn (string $part, int $count): array => ['term_id' => $terms[$parts[$part]], 'question_count' => $count, 'passing_score' => null];
        $shared = [$section('manajerial', 25), $section('sosial', 20), $section('wawancara', 10)];
        $all = 'Manajerial, sosial kultural, dan wawancara dalam satu sesi, untuk semua jabatan. Jumlah soalnya mengikuti format resmi terakhir yang kami temukan (2024). Waktunya susunan Ruang Lulus.';
        $teacher = 'Teknis Guru Ahli Pertama, manajerial, sosial kultural, dan wawancara dalam satu sesi. Jumlah soalnya mengikuti format resmi terakhir yang kami temukan (2024). Aslinya wawancara dikerjakan terpisah selama 10 menit.';

        foreach ([
            ['pppk-01', 'simulasi-pppk-paket-1', 'Simulasi PPPK Paket 1', $all, 50, Tier::Free, $shared],
            ['pppk-02', 'simulasi-pppk-paket-2', 'Simulasi PPPK Paket 2', $all, 50, Tier::Premium, $shared],
            ['pppk-guru-01', 'simulasi-pppk-guru-paket-1', 'Simulasi PPPK Guru Paket 1', $teacher, 130, Tier::Premium, [$section('teknis', 90), ...$shared]],
        ] as [$packet, $slug, $title, $description, $minutes, $tier, $sections]) {
            ExamRepository::save([
                'term_id' => $terms[$root],
                'slug' => $slug,
                'title' => $title,
                'description' => $description,
                'duration_minutes' => $minutes,
                'reference_year' => 2024,
                'packet' => $packet,
                'min_tier' => $tier->value,
                'status' => ExamStatus::Draft->value,
            ], $sections);
        }

        return true;
    }

    /**
     * PPPK dibagi menurut jabatan: 18 paket sampai Premium dan 35 paket sampai Pro.
     *
     * @param array<string, int> $terms
     */
    private static function extendContractTo35(array $terms): bool
    {
        $root = 'asn/pppk';
        $keys = ["{$root}/kompetensi-teknis", "{$root}/kompetensi-manajerial", "{$root}/kompetensi-sosial-kultural", "{$root}/wawancara"];

        if (array_diff([$root, ...$keys], array_keys($terms)) !== []) {
            return false;
        }

        $sections = static fn (array $counts): array => array_map(
            static fn (string $key, int $count): array => ['term_id' => $terms[$key], 'question_count' => $count, 'passing_score' => null],
            array_keys($counts),
            $counts,
        );
        $shared = $sections([$keys[1] => 25, $keys[2] => 20, $keys[3] => 10]);
        $technical = $sections([$keys[0] => 90]);
        $general = 'Manajerial, sosial kultural, dan wawancara dalam satu sesi, untuk semua jabatan. Jumlah soalnya mengikuti format resmi terakhir yang kami temukan (2024). Waktunya susunan Ruang Lulus.';
        $skill = static fn (string $job): string => "Kompetensi teknis {$job}. Jumlah soalnya mengikuti format resmi terakhir yang kami temukan (2024). Waktunya susunan Ruang Lulus.";

        // Awalan kode, nama, keterangan, menit, bagian, nomor pertama, nomor terakhir Premium, nomor terakhir Pro.
        foreach ([
            ['pppk', 'Umum', $general, 50, $shared, 3, 8, 14],
            ['pppk-guru', 'Guru', $skill('Guru Ahli Pertama'), 80, $technical, 2, 4, 8],
            ['pppk-adm', 'Pengadministrasi Perkantoran', $skill('Pengadministrasi Perkantoran'), 80, $technical, 1, 3, 7],
            ['pppk-plo', 'Penata Layanan Operasional', $skill('Penata Layanan Operasional'), 80, $technical, 1, 3, 6],
        ] as [$prefix, $name, $description, $minutes, $parts, $first, $premium, $pro]) {
            foreach (range($first, $pro) as $number) {
                ExamRepository::save([
                    'term_id' => $terms[$root],
                    'slug' => "simulasi-{$prefix}-paket-{$number}",
                    'title' => "Simulasi PPPK {$name} Paket {$number}",
                    'description' => $description,
                    'duration_minutes' => $minutes,
                    'reference_year' => 2024,
                    'packet' => sprintf('%s-%02d', $prefix, $number),
                    'min_tier' => ($number <= $premium ? Tier::Premium : Tier::Pro)->value,
                    'status' => ExamStatus::Draft->value,
                ], $parts);
            }
        }

        // Dua paket pertama dinamai sebelum ada jenis lain.
        foreach ([1, 2] as $number) {
            ExamRepository::rename(sprintf('pppk-%02d', $number), "Simulasi PPPK Paket {$number}", "Simulasi PPPK Umum Paket {$number}");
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
