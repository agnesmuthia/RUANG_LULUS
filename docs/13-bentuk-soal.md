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

Isi kolom `audio` dengan nama file, lalu masukkan filenya ke ZIP bersama CSV. MP3, M4A, atau OGG, paling besar 10 MB. MP3 paling aman untuk semua browser. Beberapa soal boleh memakai rekaman yang sama, dan filenya hanya disimpan sekali. Soal-soal itu memakai satu pemutar yang terus berjalan saat siswa pindah soal, dan berhenti begitu soalnya memakai rekaman lain. Rekaman bisa diputar berulang.

Pakai hanya rekaman buatan sendiri atau yang izinnya jelas.

## Susunan paket di dalam ZIP

Sejak versi 0.16.0, ZIP soal boleh memuat **`simulasi.csv`**. Isinya susunan paket, jadi jumlah paket Premium dan Pro bisa berbeda untuk tiap ujian tanpa mengubah kode. Simulasinya dibuat sebagai draf saat soal diimpor.

| Kolom | Isi | Wajib |
|---|---|---|
| `paket` | Penanda yang sama dengan kolom `paket` pada soal, misalnya `tka-smp-mat-01` | Ya |
| `judul` | Diawali `Simulasi`, lalu jenis dan nomor: `Simulasi TKA SMP Matematika Paket 1` | Ya |
| `kategori` | Alamat ujian, misalnya `sekolah/tka-smp` | Ya |
| `tingkat` | `gratis`, `premium`, atau `pro` | Ya |
| `menit` | 1 sampai 600 | Ya |
| `bagian` | Alamat dan jumlah soal, dipisah `\|`: `asn/cpns/twk=30@65 \| asn/cpns/tiu=35@80`. Angka setelah `@` adalah ambang nilai dan boleh tidak ditulis | Ya |
| `tahun_acuan`, `keterangan` | Tahun aturan dan penjelasan untuk member | Tidak |
| `acak_soal` | `tidak` bila urutannya harus tetap, misalnya beberapa soal memakai satu bacaan | Tidak |
| `soal_gratis` | Jumlah soal awal yang gratis, hanya untuk tingkat gratis | Tidak |
| `pengurang` | Pengurang nilai untuk jawaban salah, 0 sampai 5 | Tidak |

- Paket yang soalnya belum ditulis boleh ikut didaftarkan. Di situs tertulis "Segera hadir" setelah ada paket lain di ujian itu yang terbit.
- Paket dengan nama sama sebelum kata "Paket" dianggap satu jenis dan tampil di bawah satu judul.
- Simulasi yang sudah ada dilewati. Dengan centang **Perbarui**, draf diganti. Simulasi terbit tidak pernah diubah oleh impor.
- Satu baris yang salah menolak seluruh file, termasuk soalnya.

## Pengujian

    wp eval-file tests/uji-bentuk.php
    SANDI=... node tests/uji-bentuk.mjs
