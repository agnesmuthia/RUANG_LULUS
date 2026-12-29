<?php

/**
 * Peta kata kunci: apa yang diketik orang di mesin pencari, dan halaman mana yang menjawabnya.
 * Dipakai oleh judul beranda, daftar latihan di beranda, judul halaman ujian, dan tabel di SEO Harian.
 *
 * Kata kunci boleh ditulis sebelum isinya ada. Yang belum terbit tidak pernah tampil ke pengunjung.
 * Tujuan: kunci kategori (asn/cpns), atau "halaman:" diikuti alamat halaman.
 * Urutan kelompok menentukan nama ujian yang didahulukan di judul beranda.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

return [
    'groups' => [
        [
            'name' => 'CPNS',
            'title' => 'Latihan soal dan simulasi CAT CPNS',
            'text' => 'TWK, TIU, dan TKP mengikuti kisi-kisi SKD, dikerjakan dalam satu rangkaian seperti tes aslinya.',
            'exams' => ['asn/cpns'],
            'links' => [
                'Simulasi CAT CPNS' => 'asn/cpns',
                'Latihan soal TWK' => 'halaman:contoh-soal-twk-cpns',
                'Latihan soal TIU' => 'halaman:contoh-soal-tiu-cpns',
                'Latihan soal TKP' => 'halaman:contoh-soal-tkp-cpns',
                'Kisi-kisi SKD CPNS' => 'halaman:kisi-kisi-skd-cpns',
                'Passing grade SKD CPNS' => 'halaman:passing-grade-skd-cpns',
                'Soal SKB CPNS' => 'asn/cpns/skb',
            ],
        ],
        [
            'name' => 'TKA',
            'title' => 'Contoh soal TKA dan pembahasannya',
            'text' => 'Soal Tes Kemampuan Akademik sesuai jenjang sekolahmu, dengan langkah pengerjaannya.',
            'exams' => ['sekolah/tka-sd', 'sekolah/tka-smp', 'sekolah/tka-sma', 'sekolah/tka-smk'],
            'links' => [
                'Contoh soal TKA SD dan pembahasan' => 'sekolah/tka-sd',
                'Latihan soal TKA SMP' => 'sekolah/tka-smp',
                'Bank soal TKA SMA' => 'sekolah/tka-sma',
                'Bank soal TKA SMK' => 'sekolah/tka-smk',
            ],
        ],
        [
            'name' => 'IELTS',
            'title' => 'IELTS Academic practice test',
            'text' => 'Listening dengan rekaman dan Reading dengan bacaan panjang, dikerjakan langsung di layar.',
            'exams' => ['bahasa/ielts-academic'],
            'links' => [
                'Simulasi IELTS' => 'bahasa/ielts-academic',
                'IELTS Reading practice' => 'bahasa/ielts-academic/reading',
                'IELTS Listening practice' => 'bahasa/ielts-academic/listening',
                'Materi IELTS Writing Task 1 dan 2' => 'bahasa/ielts-academic/writing',
                'Materi IELTS Speaking' => 'bahasa/ielts-academic/speaking',
            ],
        ],
        [
            'name' => 'UTBK',
            'title' => 'Latihan soal UTBK-SNBT',
            'text' => 'Penalaran, pengetahuan umum, literasi, dan matematika dalam satu simulasi berwaktu.',
            'exams' => ['kampus/utbk-snbt'],
            'links' => [
                'Simulasi UTBK-SNBT' => 'kampus/utbk-snbt',
                'Soal penalaran umum UTBK' => 'kampus/utbk-snbt/tps/penalaran-umum',
                'Soal penalaran matematika UTBK' => 'kampus/utbk-snbt/penalaran-matematika',
                'Soal literasi bahasa Inggris UTBK' => 'kampus/utbk-snbt/literasi-bahasa-inggris',
            ],
        ],
        [
            'name' => 'TNI/Polri',
            'title' => 'Latihan soal masuk Polri dan TNI',
            'text' => 'Soal dan materi untuk calon bintara, disusun menurut tahap seleksinya.',
            'exams' => ['polri-tni/bintara-polri', 'polri-tni/bintara-tni'],
            'links' => [
                'Latihan psikotes Polri' => 'polri-tni/bintara-polri/psikotes',
                'Soal akademik dan pengetahuan umum Polri' => 'polri-tni/bintara-polri/akademik',
                'Tahapan seleksi Bintara Polri' => 'polri-tni/bintara-polri/panduan-tahapan-seleksi',
                'Latihan psikotes TNI' => 'polri-tni/bintara-tni/psikotes',
                'Tahapan seleksi Bintara TNI' => 'polri-tni/bintara-tni/panduan-tahapan-seleksi',
            ],
        ],
        [
            'name' => 'PPPK',
            'title' => 'Latihan soal PPPK',
            'text' => 'Kompetensi teknis, manajerial, sosial kultural, dan wawancara dalam satu simulasi.',
            'exams' => ['asn/pppk'],
            'links' => [
                'Simulasi CAT PPPK' => 'asn/pppk',
                'Soal kompetensi teknis PPPK' => 'asn/pppk/kompetensi-teknis',
                'Soal manajerial PPPK' => 'asn/pppk/kompetensi-manajerial',
                'Soal sosial kultural PPPK' => 'asn/pppk/kompetensi-sosial-kultural',
                'Soal wawancara PPPK' => 'asn/pppk/wawancara',
            ],
        ],
        [
            'name' => 'LPDP',
            'title' => 'Latihan soal TBS LPDP',
            'text' => 'Penalaran verbal, kuantitatif, dan pemecahan masalah dalam satu simulasi berwaktu.',
            'exams' => ['scholarship/lpdp'],
            'links' => [
                'Simulasi TBS LPDP' => 'scholarship/lpdp',
                'Soal penalaran verbal LPDP' => 'scholarship/lpdp/seleksi-bakat-skolastik/penalaran-verbal',
                'Persiapan esai LPDP' => 'scholarship/lpdp/persiapan-esai',
                'Persiapan wawancara LPDP' => 'scholarship/lpdp/wawancara',
            ],
        ],
        [
            'name' => 'OSN',
            'title' => 'Latihan soal OSN',
            'text' => 'Soal dan materi olimpiade sains menurut jenjang dan bidangnya.',
            'exams' => ['osn/osn-sd', 'osn/osn-smp', 'osn/osn-sma'],
            'links' => [
                'Latihan soal OSN SD' => 'osn/osn-sd',
                'Latihan soal OSN SMP' => 'osn/osn-smp',
                'Latihan soal OSN SMA' => 'osn/osn-sma',
            ],
        ],
    ],

    // Judul dan deskripsi hasil pencarian, dipakai setelah soalnya terbit. Isian Judul SEO di Kategori Ujian tetap didahulukan.
    'pages' => [
        'asn/pppk' => ['Contoh Soal PPPK, Pembahasan, dan Simulasi', 'Latihan soal PPPK: kompetensi teknis, manajerial, sosial kultural, dan wawancara. Kerjakan simulasinya, lalu baca pembahasan tiap soal.'],
        'sekolah/tka-sd' => ['Contoh Soal TKA SD, Pembahasan, dan Simulasi', 'Contoh soal TKA SD Matematika dan Bahasa Indonesia lengkap dengan pembahasan. Coba simulasi singkatnya gratis, langsung di peramban.'],
        'sekolah/tka-smp' => ['Contoh Soal TKA SMP, Pembahasan, dan Simulasi', 'Latihan soal TKA SMP Matematika dan Bahasa Indonesia lengkap dengan pembahasan. Coba simulasi singkatnya gratis, langsung di peramban.'],
        'sekolah/tka-sma' => ['Contoh Soal TKA SMA, Pembahasan, dan Simulasi', 'Bank soal TKA SMA Matematika, Bahasa Indonesia, dan Bahasa Inggris dengan pembahasan. Kerjakan simulasi berwaktu dan lihat nilaimu.'],
        'sekolah/tka-smk' => ['Contoh Soal TKA SMK, Pembahasan, dan Simulasi', 'Bank soal TKA SMK Matematika, Bahasa Indonesia, dan Bahasa Inggris dengan pembahasan. Kerjakan simulasi berwaktu dan lihat nilaimu.'],
        'kampus/utbk-snbt' => ['Contoh Soal UTBK-SNBT, Pembahasan, dan Simulasi', 'Latihan soal UTBK-SNBT: penalaran umum, literasi, pengetahuan kuantitatif, dan penalaran matematika, dengan simulasi dan pembahasan.'],
        'bahasa/ielts-academic' => ['IELTS Practice Test: Listening dan Reading Academic', 'Simulasi IELTS Academic: Listening dengan rekaman dan Reading, lengkap dengan nilai dan pembahasan berbahasa Indonesia.'],
        'bahasa/ielts-academic/reading' => ['IELTS Reading Practice: Latihan Soal dan Materi', 'IELTS Reading practice dengan bacaan dan soal bergaya Academic, disertai materi strategi dan pembahasan berbahasa Indonesia.'],
        'bahasa/ielts-academic/listening' => ['IELTS Listening Practice: Latihan Soal dan Materi', 'IELTS Listening practice dengan rekaman dan soal, disertai materi strategi dan pembahasan berbahasa Indonesia.'],
        'scholarship/lpdp' => ['Contoh Soal TBS LPDP, Pembahasan, dan Simulasi', 'Latihan soal Tes Bakat Skolastik LPDP: penalaran verbal, kuantitatif, dan pemecahan masalah, dengan simulasi berwaktu dan pembahasan tiap soal.'],
        'polri-tni/bintara-polri' => ['Contoh Soal Tes Akademik Bintara Polri dan Pembahasan', 'Latihan soal masuk Bintara Polri: pengetahuan umum, wawasan kebangsaan, dan penalaran, dengan simulasi dan pembahasan tiap soal.'],
        'polri-tni/bintara-polri/psikotes' => ['Contoh Soal Psikotes Polri dan Pembahasan', 'Latihan psikotes Polri untuk calon bintara, dengan materi, contoh soal, dan pembahasan cara menjawabnya.'],
        'polri-tni/bintara-tni' => ['Contoh Soal Bintara TNI: Psikotes dan Wawasan', 'Latihan soal masuk Bintara TNI: psikotes, penalaran, dan wawasan kebangsaan, dengan simulasi berwaktu dan pembahasan tiap soal.'],
        'polri-tni/bintara-tni/psikotes' => ['Contoh Soal Psikotes TNI dan Pembahasan', 'Latihan psikotes TNI untuk calon bintara, dengan materi, contoh soal, dan pembahasan cara menjawabnya.'],
    ],
];
