# Bentuk soal

Tersedia sejak versi 0.13.0. Setiap soal punya satu bentuk, diatur di **Bank Soal > Bentuk soal** atau di kolom `tipe` pada CSV.

| Kolom `tipe` | Yang dilihat siswa | Dipakai antara lain di |
|---|---|---|
| `pilihan` atau kosong | Satu jawaban dari beberapa pilihan. TKP memakai skor 1 sampai 5 | CPNS, PPPK, UTBK, TKA |
| `kompleks` | Beberapa jawaban benar, dipilih semuanya | TKA (pilihan ganda kompleks) |
| `benar_salah` | Benar atau salah untuk setiap pernyataan | TKA (kategori), OSN Biologi |
| `isian` | Kotak isian singkat | OSN |

## Mengisi skor

- `kompleks`: tulis skor yang sama pada semua jawaban benar, 0 pada yang salah. Sedikitnya dua jawaban benar.
- `benar_salah`: `opsi_a` sampai `opsi_e` berisi pernyataan. Pernyataan yang benar diberi skor yang sama, pernyataan yang salah diberi 0. Sedikitnya satu pernyataan harus benar.
- Skor itu adalah nilai seluruh soal, bukan nilai per pilihan.

Contoh satu baris: `tipe` = `benar_salah`, `skor_a` = 1, `skor_b` = 0, `skor_c` = 1. Artinya pernyataan pertama dan ketiga benar, dan soal ini bernilai 1.

## Cara menilai

Nilai didapat bila semua tanda tepat. Ini **aturan latihan Ruang Lulus**, dan ditulis di atas soalnya. Per 25 Desember 2026 kami belum menemukan penjelasan resmi tentang nilai sebagian untuk soal kompleks TKA. Yang diketahui, nilai akhir TKA memperhitungkan tingkat kesulitan dan daya beda soal ([Medcom](https://www.medcom.id/pendidikan/news-pendidikan/ob3yv68K-tiap-soal-punya-skor-berbeda-begini-cara-pengolahan-nilai-tka)), jadi nilai latihan tidak boleh disebut perkiraan nilai TKA.

## Nilai minus

Di **Simulasi > Ubah > Pengurang nilai untuk jawaban salah**. Isi 1 untuk aturan seperti benar +4, salah -1, kosong 0. Aturannya tampil di lembar ujian. Soal berbobot seperti TKP tidak terpengaruh. Perubahan hanya berlaku untuk pengerjaan yang dimulai sesudahnya.

## Rekaman suara

Isi kolom `audio` dengan nama file, lalu masukkan filenya ke ZIP bersama CSV. MP3, M4A, atau OGG, paling besar 10 MB. MP3 paling aman untuk semua browser. Beberapa soal boleh memakai rekaman yang sama, dan filenya hanya disimpan sekali. Rekaman bisa diputar berulang.

Pakai hanya rekaman buatan sendiri atau yang izinnya jelas.

## Pengujian

    wp eval-file tests/uji-bentuk.php
    SANDI=... node tests/uji-bentuk.mjs
