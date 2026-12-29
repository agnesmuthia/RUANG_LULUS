<?php

/**
 * Struktur awal kategori ujian. Hanya dipakai sekali saat pemasangan.
 * Setelah itu kategori diubah lewat wp-admin > RUANG LULUS > Kategori Ujian.
 *
 * Format anak: 'Nama' atau 'Nama' => [anak-anaknya].
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$materiSeleksi = [
    'Akademik',
    'Psikotes',
    'Penalaran',
    'Wawasan Kebangsaan',
    'Latihan Wawancara',
    'Persiapan Jasmani Umum',
    'Panduan Tahapan Seleksi',
];

// SKB guru: pedagogik untuk semua guru, lalu mata pelajaran formasi 2026.
$materiGuru = [
    'Pedagogik' => ['Mengenal Murid', 'Teori Belajar', 'Merancang Pembelajaran', 'Asesmen', 'Profesi dan Lingkungan Sekolah'],
    'Matematika',
    'Bahasa Indonesia',
    'Bahasa Inggris',
    'IPA',
    'IPS',
    'Fisika',
    'Kimia',
    'Biologi',
    'Ekonomi',
    'Geografi',
    'Sejarah',
    'Sosiologi',
    'PPKn',
    'Seni Budaya',
    'Penjasorkes',
    'TIK',
    'Koding dan Kecerdasan Artifisial',
    'Prakarya dan Kewirausahaan',
    'Bimbingan Konseling',
    'Kelas SD',
    'Agama Islam',
    'Agama Kristen',
    'Agama Katolik',
    'Bahasa Arab',
    'Bahasa Mandarin',
    'Bahasa Perancis',
];

// Tahap dan bidang menurut Panduan OSN 2026 dari Pusat Prestasi Nasional.
$tahapOsn = ['OSN-K', 'OSN-P', 'OSN Nasional'];
$bidangDasar = ['Matematika', 'IPA', 'IPS'];

return [
    'asn' => [
        'name' => 'Ruang ASN',
        'description' => 'Persiapan seleksi CPNS, PPPK, dan sekolah kedinasan.',
        'children' => [
            'CPNS' => [
                'TWK' => [
                    'Pancasila',
                    'UUD 1945',
                    'NKRI',
                    'Bhinneka Tunggal Ika',
                    'Nasionalisme',
                    'Integritas',
                    'Bela Negara',
                    'Bahasa Indonesia',
                ],
                'TIU' => ['Verbal', 'Numerik', 'Figural', 'Penalaran Logis'],
                'TKP' => [],
                'SKB' => [
                    'Guru' => $materiGuru,
                    'Polisi Kehutanan Pemula',
                    'Pengaman Pemasyarakatan Pemula',
                    'Statistisi Ahli Pertama',
                    'Pengolah Data dan Informasi',
                    'Analis Hak Asasi Manusia Ahli Pertama',
                    'Penyuluh Pertanian Ahli Pertama',
                    'Dosen Asisten Ahli',
                    'Auditor Ahli Pertama',
                    'Penelaah Teknis Kebijakan',
                ],
            ],
            'PPPK' => [
                'Kompetensi Teknis',
                'Kompetensi Manajerial',
                'Kompetensi Sosial Kultural',
                'Wawancara',
            ],
            'Sekolah Kedinasan' => [],
            'Seleksi Kompetensi ASN' => [],
        ],
    ],
    'scholarship' => [
        'name' => 'Ruang Scholarship',
        'description' => 'Persiapan beasiswa dalam dan luar negeri, dari berkas sampai wawancara.',
        'children' => [
            'LPDP' => [
                'Seleksi Administrasi',
                'Seleksi Bakat Skolastik' => ['Penalaran Verbal', 'Penalaran Kuantitatif', 'Pemecahan Masalah'],
                'Wawancara',
                'Persiapan Esai',
                'Rencana Studi',
                'Rencana Kontribusi',
            ],
            'Australia Awards Scholarship' => [],
            'Beasiswa Unggulan' => [],
            'Beasiswa Luar Negeri Lainnya' => [],
        ],
    ],
    'sekolah' => [
        'name' => 'Ruang Sekolah',
        'description' => 'Latihan Tes Kemampuan Akademik (TKA) untuk SD, SMP, SMA, dan SMK.',
        'children' => [
            'TKA SD' => ['Bahasa Indonesia', 'Matematika'],
            'TKA SMP' => ['Bahasa Indonesia', 'Matematika'],
            'TKA SMA' => ['Bahasa Indonesia', 'Matematika', 'Bahasa Inggris', 'Mata Pelajaran Pilihan'],
            'TKA SMK' => ['Mata Pelajaran Wajib', 'Mata Pelajaran Pilihan', 'Teori Kompetensi Kejuruan'],
        ],
    ],
    'kampus' => [
        'name' => 'Ruang Kampus',
        'description' => 'Persiapan UTBK-SNBT dan seleksi mandiri perguruan tinggi.',
        'children' => [
            'UTBK-SNBT' => [
                'TPS' => [
                    'Penalaran Umum',
                    'Pengetahuan dan Pemahaman Umum',
                    'Pemahaman Bacaan dan Menulis',
                    'Pengetahuan Kuantitatif',
                ],
                'Literasi Ilmu Pengetahuan',
                'Literasi Bahasa Inggris',
                'Penalaran Matematika',
            ],
            'Seleksi Mandiri PTN' => [],
            'Seleksi Mandiri PTS' => [],
        ],
    ],
    'polri-tni' => [
        'name' => 'Ruang POLRI & TNI',
        'description' => 'Latihan akademik, psikotes, dan panduan tahapan seleksi POLRI dan TNI.',
        'children' => [
            'Akpol' => $materiSeleksi,
            'Bintara Polri' => $materiSeleksi,
            'Tamtama Polri' => $materiSeleksi,
            'Akademi Militer' => $materiSeleksi,
            'Bintara TNI' => $materiSeleksi,
            'Tamtama TNI' => $materiSeleksi,
        ],
    ],
    'karier' => [
        'name' => 'Ruang Karier',
        'description' => 'Persiapan tes rekrutmen BUMN dan perusahaan swasta.',
        'children' => [
            'Rekrutmen Bersama BUMN' => ['Kompetensi Bidang'],
            'Rekrutmen Perusahaan Swasta' => [],
            'Psikotes Kerja' => ['Tes Numerik', 'Tes Verbal', 'Tes Logika'],
            'Bahasa Inggris Kerja' => [],
            'Wawancara Kerja' => [],
        ],
    ],
    'guru' => [
        'name' => 'Ruang Guru',
        'description' => 'Persiapan PPG, UKPPPG, dan pengembangan kompetensi guru.',
        'children' => [
            'PPG' => ['Perangkat Pembelajaran', 'Praktik Pembelajaran'],
            'UKPPPG' => ['Pedagogik', 'Profesional Bidang Studi', 'Studi Kasus'],
            'Tes Kompetensi Guru' => [],
        ],
    ],
    'bahasa' => [
        'name' => 'Ruang Bahasa',
        'description' => 'Latihan TOEFL, IELTS, dan bahasa Inggris akademik.',
        'children' => [
            'TOEFL ITP' => [],
            'TOEFL iBT' => [],
            'IELTS Academic' => ['Listening', 'Reading', 'Writing', 'Speaking'],
            'IELTS General Training' => [],
            'Academic English' => [],
        ],
    ],
    'osn' => [
        'name' => 'Ruang OSN',
        'description' => 'Persiapan Olimpiade Sains Nasional untuk SD, SMP, dan SMA, dari tingkat kabupaten sampai nasional.',
        'children' => [
            'OSN SD' => [...$tahapOsn, ...$bidangDasar],
            'OSN SMP' => [...$tahapOsn, ...$bidangDasar],
            'OSN SMA' => [
                ...$tahapOsn,
                'Matematika', 'Fisika', 'Kimia', 'Informatika', 'Biologi', 'Astronomi', 'Ekonomi', 'Kebumian', 'Geografi',
            ],
        ],
    ],
];
