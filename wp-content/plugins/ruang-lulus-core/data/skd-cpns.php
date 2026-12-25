<?php

/**
 * Fakta resmi SKD CPNS yang tampil di halaman kisi-kisi, passing grade, kalkulator, dan halaman CPNS.
 * Ubah hanya setelah membaca peraturan terbarunya, lalu perbarui `checked`.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

return [
    'year' => 2026,
    'checked' => '2026-12-25',
    'rule' => 'KepmenPANRB Nomor 674 Tahun 2026',
    'url' => 'https://data-jdih.menpan.go.id/dokumen/2026kepmenpanrb674.pdf',
    'minutes' => 100,
    // Hanya untuk pelamar kebutuhan khusus disabilitas dengan disabilitas sensorik netra.
    'minutes_blind' => 130,
    // Jadwal tidak ditampilkan lagi setelah hari terakhirnya lewat.
    'schedule' => [
        'from' => '2027-02-02',
        'to' => '2027-02-21',
        'source' => 'detikJatim, dari jadwal SSCASN BKN',
        'url' => 'https://www.detik.com/jatim/berita/d-8809443/pendaftaran-cpns-diperpanjang-hingga-27-desember-2026-ini-jadwal-terbaru/amp',
    ],
    // `topics`: nama materi resmi, lalu penjelasan singkat buatan Ruang Lulus.
    'sections' => [
        'twk' => [
            'name' => 'TWK',
            'full' => 'Tes Wawasan Kebangsaan',
            'questions' => 30,
            'threshold' => 65,
            'scoring' => 'Benar 5, salah atau kosong 0',
            'topics' => [
                'Nasionalisme' => 'Mendahulukan kepentingan bangsa dan menghargai identitas nasional, biasanya dalam kasus sehari-hari.',
                'Integritas' => 'Jujur, konsisten, dan menolak konflik kepentingan atau gratifikasi.',
                'Bela negara' => 'Peran warga dan aparatur dalam menjaga negara, sesuai tugasnya.',
                'Empat konsensus kebangsaan' => 'Pancasila, UUD 1945, NKRI, dan Bhinneka Tunggal Ika: isi, sejarah, dan penerapannya.',
                'Bahasa Indonesia' => 'Ide pokok, simpulan, kalimat efektif, serta ejaan.',
            ],
        ],
        'tiu' => [
            'name' => 'TIU',
            'full' => 'Tes Intelegensia Umum',
            'questions' => 35,
            'threshold' => 80,
            'scoring' => 'Benar 5, salah atau kosong 0',
            'topics' => [
                'Verbal: silogisme' => 'Menarik simpulan yang pasti benar dari beberapa pernyataan.',
                'Verbal: penalaran induktif' => 'Menilai simpulan umum dari data atau contoh yang diberikan.',
                'Verbal: analitis' => 'Menyusun urutan, posisi, atau jadwal dari sejumlah syarat.',
                'Numerik: berhitung' => 'Operasi hitung, pecahan, persen, dan perbandingan.',
                'Numerik: deret angka' => 'Menemukan pola lalu mengisi bilangan berikutnya.',
                'Numerik: perbandingan kuantitatif' => 'Menentukan mana yang lebih besar antara dua besaran.',
                'Numerik: soal cerita' => 'Mengubah cerita tentang jarak, kerja, atau harga menjadi hitungan.',
                'Figural: serial' => 'Melanjutkan urutan gambar.',
                'Figural: analogi' => 'Mencari gambar dengan hubungan yang sama.',
                'Figural: penalaran matriks' => 'Melengkapi kotak kosong pada susunan gambar.',
            ],
        ],
        'tkp' => [
            'name' => 'TKP',
            'full' => 'Tes Karakteristik Pribadi',
            'questions' => 45,
            'threshold' => 166,
            'scoring' => 'Setiap jawaban bernilai 1 sampai 5, kosong 0',
            'topics' => [
                'Pelayanan publik' => 'Melayani dengan ramah, cepat, dan sesuai aturan.',
                'Jejaring kerja' => 'Membangun kerja sama di dalam dan di luar kantor.',
                'Sosial budaya' => 'Bekerja baik dengan orang yang latar belakangnya berbeda.',
                'Adaptasi teknologi informasi dan komunikasi' => 'Mau belajar dan memakai teknologi untuk pekerjaan.',
                'Profesionalisme' => 'Menuntaskan tugas sesuai peran, waktu, dan mutu.',
                'Anti radikalisme' => 'Menolak kekerasan dan paham yang bertentangan dengan negara, dengan cara yang tepat.',
            ],
        ],
    ],
    // Kebutuhan khusus memakai nilai total dan nilai TIU, bukan nilai setiap tes.
    'special' => [
        ['name' => 'Lulusan terbaik (cum laude) dan diaspora', 'total' => 311, 'tiu' => 85],
        ['name' => 'Penyandang disabilitas dan putra/putri Papua', 'total' => 286, 'tiu' => 60],
    ],
];
