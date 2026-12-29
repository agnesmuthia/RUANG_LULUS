<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use RuangLulus\Core\Questions\QuestionRepository;

/** Mengisi kategori awal. Kategori yang sudah pernah dibuat tidak ditimpa dan tidak dibuat ulang setelah dihapus admin. */
final class CatalogSeeder
{
    private const string OPTION = 'rl_seeded_categories';

    /** Kalimat pembuka halaman yang dibuka lebih dulu. Juga menjadi deskripsinya di Google. */
    private const array DESCRIPTIONS = [
        'osn/osn-sd' => 'Persiapan Olimpiade Sains Nasional jenjang SD, dari tingkat kabupaten sampai nasional.',
        'osn/osn-smp' => 'Persiapan Olimpiade Sains Nasional jenjang SMP, dari tingkat kabupaten sampai nasional.',
        'osn/osn-sma' => 'Persiapan Olimpiade Sains Nasional jenjang SMA, dari tingkat kabupaten sampai nasional.',
        'osn/osn-sd/osn-k' => 'Olimpiade Sains Nasional tingkat kabupaten dan kota untuk jenjang SD.',
        'osn/osn-sd/osn-p' => 'Olimpiade Sains Nasional tingkat provinsi untuk jenjang SD.',
        'osn/osn-sd/osn-nasional' => 'Olimpiade Sains Nasional tingkat nasional untuk jenjang SD.',
        'osn/osn-smp/osn-k' => 'Olimpiade Sains Nasional tingkat kabupaten dan kota untuk jenjang SMP.',
        'osn/osn-smp/osn-p' => 'Olimpiade Sains Nasional tingkat provinsi untuk jenjang SMP.',
        'osn/osn-smp/osn-nasional' => 'Olimpiade Sains Nasional tingkat nasional untuk jenjang SMP.',
        'osn/osn-sma/osn-k' => 'Olimpiade Sains Nasional tingkat kabupaten dan kota untuk jenjang SMA.',
        'osn/osn-sma/osn-p' => 'Olimpiade Sains Nasional tingkat provinsi untuk jenjang SMA.',
        'osn/osn-sma/osn-nasional' => 'Olimpiade Sains Nasional tingkat nasional untuk jenjang SMA.',
        'asn/cpns' => 'Latihan soal SKD CPNS untuk TWK, TIU, dan TKP, lengkap dengan pembahasan dan simulasi berwaktu yang formatnya mengikuti KepmenPANRB Nomor 674 Tahun 2026.',
        'asn/cpns/twk' => 'Latihan soal Tes Wawasan Kebangsaan: Pancasila, UUD 1945, NKRI, nasionalisme, integritas, bela negara, dan Bahasa Indonesia, dengan sumber di setiap pembahasan.',
        'asn/cpns/tiu' => 'Latihan soal Tes Intelegensia Umum: verbal, numerik, figural, dan penalaran logis, dengan langkah pengerjaan yang bisa kamu ikuti satu per satu.',
        'asn/cpns/tkp' => 'Latihan soal Tes Karakteristik Pribadi tentang situasi kerja dan pelayanan publik. Setiap pilihan punya skor, dan pembahasannya menjelaskan alasannya.',
        'asn/cpns/skb/polisi-kehutanan-pemula' => 'Materi dan latihan soal SKB CPNS Polisi Kehutanan Pemula jalur SMA: delapan materi pokok, simulasi 100 soal, dan persiapan kesamaptaan.',
        'asn/cpns/skb/pengaman-pemasyarakatan-pemula' => 'Materi dan latihan soal SKB CPNS Pengaman Pemasyarakatan Pemula: peraturan Pemasyarakatan, tata tertib dan pengamanan, simulasi 100 soal.',
        'asn/cpns/skb/statistisi-ahli-pertama' => 'Materi dan latihan soal SKB CPNS Statistisi Ahli Pertama: statistik, survei, pengolahan dan analisis data, simulasi 100 soal.',
        'asn/cpns/skb/pengolah-data-dan-informasi' => 'Materi dan latihan soal SKB CPNS Pengolah Data dan Informasi: Satu Data Indonesia, spreadsheet, basis data, dan naskah dinas, simulasi 100 soal.',
        'asn/cpns/skb/analis-hak-asasi-manusia-ahli-pertama' => 'Materi dan latihan soal SKB CPNS Analis Hak Asasi Manusia Ahli Pertama: konsep dan instrumen HAM, analisis kasus, simulasi 100 soal.',
        'asn/cpns/skb/penyuluh-pertanian-ahli-pertama' => 'Materi dan latihan soal SKB CPNS Penyuluh Pertanian Ahli Pertama: ilmu pertanian, programa, metode penyuluhan, simulasi 100 soal.',
        'asn/cpns/skb/dosen-asisten-ahli' => 'Materi dan latihan soal SKB CPNS Dosen Asisten Ahli: penalaran, dimensi psikologi, bahasa Inggris, dan Tridharma, simulasi 100 soal.',
        'asn/cpns/skb/auditor-ahli-pertama' => 'Materi dan latihan soal SKB CPNS Auditor Ahli Pertama: standar audit, risiko, kecurangan, dan kertas kerja, simulasi 100 soal.',
        'asn/cpns/skb/penelaah-teknis-kebijakan' => 'Materi dan latihan soal SKB CPNS Penelaah Teknis Kebijakan: regulasi, analisis kebijakan, dan telaah staf, simulasi 100 soal.',
    ];

    /** Subtes yang diganti penyelenggara: kunci lama => nama baru. UTBK 2027 mengganti Literasi Bahasa Indonesia. */
    private const array RENAMED = [
        'kampus/utbk-snbt/literasi-bahasa-indonesia' => 'Literasi Ilmu Pengetahuan',
    ];

    /** Isinya selalu diberi akhiran nama induk dan tidak dihitung, supaya alamat kategori lama tidak ikut berubah. */
    private const string SUFFIXED = 'Guru';

    /** @var array<string, int> kunci => term_id */
    private array $seeded;

    /** @var array<string, int> berapa kali sebuah slug muncul pada data awal */
    private array $slugUsage = [];

    private function __construct()
    {
        $this->seeded = (array) get_option(self::OPTION, []);
    }

    public static function run(): void
    {
        $seeder = new self();
        $rooms = require RL_CORE_DIR . '/data/kategori.php';
        $order = 0;

        foreach ($rooms as $room) {
            $seeder->countSlugs($room['children']);
        }

        $seeder->rename();

        foreach ($rooms as $slug => $room) {
            $id = $seeder->create($slug, 0, $slug, $room['name'], ++$order, $room['description']);
            $seeder->createChildren($room['children'], $slug, $id);
        }

        $seeder->describe();
        update_option(self::OPTION, $seeder->seeded, false);
        Catalog::forget();
    }

    /** Kategori yang sudah berisi soal atau namanya sudah diubah admin tidak disentuh, dan yang baru dibuat di sebelahnya. */
    private function rename(): void
    {
        foreach (self::RENAMED as $key => $name) {
            $term = get_term($this->seeded[$key] ?? 0, CategoryTaxonomy::NAME);

            if (! $term instanceof \WP_Term || $term->count > 0 || sanitize_title($term->name) !== basename($key) || QuestionRepository::ids(['term_id' => $term->term_id]) !== []) {
                continue;
            }

            $newKey = dirname($key) . '/' . sanitize_title($name);
            wp_update_term($term->term_id, CategoryTaxonomy::NAME, ['name' => $name, 'slug' => sanitize_title($name)]);
            update_term_meta($term->term_id, CategoryTaxonomy::META_KEY, $newKey);
            $this->seeded[$newKey] = $term->term_id;
            unset($this->seeded[$key]);
        }
    }

    /** Hanya mengisi keterangan yang masih kosong. Tulisan admin tidak pernah diganti. */
    private function describe(): void
    {
        foreach (self::DESCRIPTIONS as $key => $description) {
            $term = get_term($this->seeded[$key] ?? 0, CategoryTaxonomy::NAME);

            if ($term instanceof \WP_Term && $term->description === '') {
                wp_update_term($term->term_id, CategoryTaxonomy::NAME, ['description' => $description]);
            }
        }
    }

    /** @param array<int|string, mixed> $children */
    private function createChildren(array $children, string $parentKey, int $parentId, string $parentSlug = ''): void
    {
        if ($parentId === 0) {
            return;
        }

        $order = 0;

        foreach ($children as $name => $grandChildren) {
            if (is_int($name)) {
                [$name, $grandChildren] = [$grandChildren, []];
            }

            $part = sanitize_title($name);
            $key = "{$parentKey}/{$part}";
            // Slug taksonomi harus unik, jadi "matematika" di bawah TKA SD menjadi "matematika-tka-sd".
            $slug = $parentSlug === sanitize_title(self::SUFFIXED) || ($this->slugUsage[$part] ?? 1) > 1 ? "{$part}-{$parentSlug}" : $part;
            $id = $this->create($key, $parentId, $slug, $name, ++$order);

            $this->createChildren($grandChildren, $key, $id, $part);
        }
    }

    /** @param array<int|string, mixed> $children */
    private function countSlugs(array $children): void
    {
        foreach ($children as $name => $grandChildren) {
            $slug = sanitize_title(is_int($name) ? $grandChildren : $name);
            $this->slugUsage[$slug] = ($this->slugUsage[$slug] ?? 0) + 1;

            if (is_array($grandChildren) && $name !== self::SUFFIXED) {
                $this->countSlugs($grandChildren);
            }
        }
    }

    /** @return int 0 bila kategori sudah dihapus admin atau gagal dibuat. */
    private function create(string $key, int $parentId, string $slug, string $name, int $order, string $description = ''): int
    {
        if (isset($this->seeded[$key])) {
            return term_exists($this->seeded[$key], CategoryTaxonomy::NAME) ? $this->seeded[$key] : 0;
        }

        $result = wp_insert_term($name, CategoryTaxonomy::NAME, [
            'parent' => $parentId,
            'slug' => $slug,
            'description' => $description,
        ]);

        if (is_wp_error($result)) {
            return 0;
        }

        $id = (int) $result['term_id'];
        $isFirstToLaunch = $key === 'asn' || str_starts_with("{$key}/", 'asn/cpns/');

        update_term_meta($id, CategoryTaxonomy::META_KEY, $key);
        update_term_meta($id, CategoryTaxonomy::META_ORDER, $order);
        update_term_meta(
            $id,
            CategoryTaxonomy::META_STATUS,
            ($isFirstToLaunch ? CategoryStatus::Next : CategoryStatus::Preparing)->value,
        );

        if ($parentId === 0) {
            update_term_meta($id, CategoryTaxonomy::META_ICON, $key);
        }

        return $this->seeded[$key] = $id;
    }
}
