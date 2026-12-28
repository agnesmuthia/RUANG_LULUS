# Panduan Phase 2: CPNS

## Memperbarui dari versi sebelumnya

Halaman, pengaturan, kategori, dan akun siswa tersimpan di database. File zip hanya mengganti kode, jadi teks yang sudah diedit di **Pages** tetap ada.

1. Cadangkan dulu. Di Local, klik kanan nama situs, lalu **Export**. Simpan filenya.
2. **Plugins > Add Plugin > Upload Plugin**, pilih `ruang-lulus-core.zip`, klik **Install Now**.
3. WordPress menampilkan perbandingan versi. Klik **Replace current with uploaded**.
4. **Appearance > Themes > Add Theme > Upload Theme**, pilih `ruang-lulus.zip`, klik **Install Now**, lalu **Replace installed with uploaded**.
5. Buka menu **RUANG LULUS**. Tabel baru dan halaman Simulasi, Ujian, serta Hasil dibuat otomatis.

Jangan menghapus plugin lama sebelum memasang yang baru. Cukup timpa lewat langkah 3.

Yang tertimpa hanya perubahan yang dibuat langsung di file tema atau plugin, misalnya lewat VS Code. Kalau pernah mengubah file, simpan salinannya dulu.

## Paket simulasi

| Simulasi | Terbuka untuk | Penanda soal |
|---|---|---|
| Simulasi SKD CPNS Paket 1 | Semua siswa | `cpns-01` |
| Simulasi SKD CPNS Paket 2 sampai 30 | Premium dan Pro | `cpns-02` sampai `cpns-30` |
| Simulasi SKD CPNS Paket 31 sampai 55 | Pro | `cpns-31` sampai `cpns-55` |
| PPPK Umum Paket 1; 2 sampai 8; 9 sampai 14 | Semua; Premium; Pro | `pppk-01` sampai `pppk-14` |
| PPPK Guru Paket 1 sampai 4; 5 sampai 8 | Premium; Pro | `pppk-guru-01` sampai `pppk-guru-08` |
| PPPK Pengadministrasi Perkantoran Paket 1 sampai 3; 4 sampai 7 | Premium; Pro | `pppk-adm-01` sampai `pppk-adm-07` |
| PPPK Penata Layanan Operasional Paket 1 sampai 3; 4 sampai 6 | Premium; Pro | `pppk-plo-01` sampai `pppk-plo-06` |

Semuanya dibuat sebagai draf. Pengunjung melihat paket member yang masih draf sebagai **Segera hadir**. Setiap simulasi hanya memakai soal yang bertanda paketnya, dan soal paket member tidak muncul di latihan gratis. Tingkat setiap paket bisa diubah di **RUANG LULUS > Simulasi > Ubah**.

### Paket soal SKB guru

- Setiap mata pelajaran punya satu draf, misalnya **Simulasi SKB Guru Fisika Paket 1** dengan penanda `skb-guru-fisika-01`: 100 soal, 90 menit, tanpa ambang batas, untuk Premium CPNS dan Pro.
- Jumlah soal bisa diubah di **RUANG LULUS > Simulasi > Ubah**, misalnya 80 untuk jabatan yang dominan hitungan.
- Pengunjung baru melihat paketnya setelah terbit. Tempatnya di halaman mata pelajaran itu, di bawah materi, terpisah dari 55 paket SKD.
- Soal SKB tidak pernah dipakai untuk latihan singkat atau simulasi singkat, juga untuk member.
- Jabatan selain guru, misalnya Polisi Kehutanan Pemula, tidak punya draf bawaan. Drafnya dibuat oleh `simulasi.csv` di dalam ZIP soal.

### Paket soal PPPK

- Tiga draf dibuat otomatis: `pppk-01` (gratis), `pppk-02` (Premium), dan `pppk-guru-01` (Premium).
- Susunannya mengikuti format resmi terakhir yang kami temukan (2024), tanpa ambang batas. Cek lagi begitu aturan baru terbit.

## Simulasi singkat di halaman ujian

Halaman CPNS langsung menampilkan 45 soal: 15 TWK, 15 TIU, dan 15 TKP dalam satu rangkaian selama 40 menit. Pengunjung tidak perlu masuk. Waktu berjalan sejak soal pertama dijawab, dan jawaban terkumpul sendiri saat waktunya habis. Hasilnya berisi poin, jumlah benar dan salah, serta pembahasan setiap soal.

- Soalnya diambil dari paket gratis yang sudah terbit, jadi akan ditemui lagi di Paket 1. Paket member tidak pernah dipakai.
- Tim melihatnya juga saat Paket 1 masih draf.
- Kunci dikirim server setelah jawaban dikumpulkan. Jawaban pengunjung tidak disimpan.
- Ujian lain mendapat simulasi singkat yang sama setelah paket gratisnya terbit, kecuali paket yang hanya gratis separuh seperti OSN.

## Menu ujian di kepala situs

Isinya Beranda, CPNS, PPPK, TNI/Polri, LPDP, IELTS, TKA, OSN, Simulasi, dan Materi. Tanda **Disiapkan** hilang sendiri setelah status kategorinya diubah di **RUANG LULUS > Kategori Ujian**. Kategori yang disembunyikan tidak tampil.

Di komputer, daftar terbuka saat kursor diarahkan ke namanya. Di HP, ketuk namanya. Isi menu CPNS:

- **SKD** langsung membuka simulasi gratis 45 soal, dengan paket lain di bawahnya.
- **SKB** membuka semua paket SKB per mata pelajaran.
- **Materi** membuka materi SKD dan SKB.

Jumlah paket di sampingnya mengikuti langganan orang yang sedang masuk.

Untuk menyusun menu sendiri, buat menu di **Appearance > Menus** dan pilih lokasi **Menu utama**. Menu itu menggantikan daftar bawaan.

## Mengisi soal

1. **RUANG LULUS > Impor Soal**, pilih file ZIP soal, klik **Impor**. ZIP soal tidak perlu diekstrak.
2. Semua soal masuk dengan status Menunggu tinjauan.
3. Ingin melihat simulasinya dulu? Buka **RUANG LULUS > Simulasi**, klik **Coba draf** pada Paket 1.
4. **RUANG LULUS > Tinjau Soal**. Kerjakan soalnya, cocokkan kunci dan pembahasannya, buka sumbernya, lalu klik **Benar, verifikasi**. Bila ada yang keliru, klik **Ubah isi**.
   Bila paket sudah selesai ditinjau di luar situs, pakai kotak **Terbitkan paket sekaligus** di bawah halaman itu. Pilih satu paket, atau semua paket satu ujian yang menunggu. Simulasinya ikut terbit bila soalnya cukup, jadi langkah 5 dan 6 tidak diperlukan.
5. **RUANG LULUS > Bank Soal**, centang soal terverifikasi, pilih **Terbitkan yang terverifikasi**, klik **Apply**. Satu halaman berisi 25 soal.
6. **RUANG LULUS > Simulasi**, tekan **Terbitkan** di baris paketnya. Tombol itu baru muncul setelah semua soalnya terbit. Bila belum, kolom **Kesiapan soal terbit** menyebutkan kekurangannya.
7. **RUANG LULUS > Kategori Ujian**, ubah CPNS, TWK, TIU, TKP, dan materinya menjadi **Sudah dibuka**.

Soal terbit yang isinya diubah kembali ke antrean tinjauan. Selama ada soal yang belum terbit ulang, simulasi paket itu belum bisa dimulai. Riwayat dan sesi yang sudah berjalan tetap memakai soal dan kunci yang lama. Memindahkan soal ke paket lain tidak.

## Format file soal

CSV UTF-8, atau ZIP berisi satu CSV beserta gambar dan rekamannya. Bentuk soal selain pilihan ganda dijelaskan di `13-bentuk-soal.md`. Contoh kosong bisa diunduh di halaman Impor Soal.

- `kode` harus unik di semua paket.
- `kategori` dan `topik` tampil di samping nama subtes pada setiap soal, misalnya **TWK** Nasionalisme atau **TIU** Numerik, Deret angka. Tulis `topik` persis seperti nama materi di kisi-kisi resmi.
- `paket` boleh kosong. Soal tanpa paket hanya dipakai untuk latihan dan simulasi campuran.
- Skor: isi 5 pada satu pilihan untuk soal benar atau salah, atau 1 sampai 5 pada setiap pilihan untuk soal berbobot seperti TKP.
- Bila satu baris salah, tidak ada soal yang masuk.

## Akses gratis dan Premium

| | Gratis | Premium |
|---|---|---|
| Simulasi | Paket gratis, 1 kali dalam 7 hari | Paket sesuai tingkatnya, tanpa batas |
| Latihan | 20 soal per hari, tingkat Pemula dan Menengah | Semua tingkat, tanpa batas |
| Pembahasan simulasi | Lengkap | Lengkap |

Angkanya diatur di **RUANG LULUS > Pengaturan**. Batas ini tidak berlaku untuk akun tim. Akses Premium diberikan admin lewat **RUANG LULUS > Akun Member > Atur akses**. Pembelian: lihat `09-pembayaran.md`.

Siswa melihat paket dan tanggal berakhirnya di dasbor. Setelah masanya habis, paket member tertutup lagi, sedangkan riwayat dan nilainya tetap tersimpan.

### Memantau pelanggan

- **RUANG LULUS > Ringkasan**, kotak **Pelanggan paket**: jumlah siswa Premium, Pro, dan Gratis, jumlah per paket, serta yang akan habis dalam 7 hari dan yang habis dalam 30 hari terakhir.
- **RUANG LULUS > Akun Member**: kolom Paket menampilkan nama paket, tanggal berakhir, dan sisa harinya. Saringan **Premium**, **Pro**, **Akan habis**, dan **Sudah habis** ada di atas tabel.
- Angka merah di menu **Akun Member** adalah jumlah siswa yang paketnya akan habis.

Tidak ada yang perlu dijalankan saat paket habis. Server memeriksa tanggal berakhir setiap kali konten dibuka, jadi akun langsung kembali ke Gratis. Paket yang sudah diperpanjang tidak ditandai akan habis.

## Laporan soal keliru

Di bawah setiap pembahasan ada tautan **Laporkan soal ini**. Kode soalnya sudah terisi, siswa tinggal menulis bagian yang keliru. Laporannya masuk ke **RUANG LULUS > Pesan Masuk** dengan tautan **Buka soal ini**.

## Status Phase 2

| Bagian | Status |
|---|---|
| Bank soal TWK, TIU, TKP, pembahasan, dan empat level | Selesai |
| Simulasi CAT, penilaian, ambang nilai, riwayat | Selesai |
| Akses Gratis, Premium, dan Pro | Selesai, diberikan admin sampai pembayaran dibuka di Phase 3 |
| Isi Paket 1 | Siap, diterbitkan pengelola |
| Isi Paket 2 sampai 10 | Selesai, diterbitkan pengelola |
| Isi Paket 11 sampai 55 | Belum ditulis |

## Supaya mudah ditemukan di Google

Sudah otomatis: judul dan deskripsi setiap halaman, alamat kanonis, gambar saat dibagikan, data terstruktur, dan peta situs. Halaman yang belum berisi tidak diindeks. Bila Rank Math diaktifkan, plugin ini berhenti mencetak tag yang sama.

Yang perlu dilakukan pengelola setelah situs online:

1. **Settings > Reading**, pastikan **Discourage search engines** tidak dicentang.
2. Daftarkan situs di [Google Search Console](https://search.google.com/search-console), pilih **URL prefix**, lalu cara verifikasi **HTML tag**.
3. Tempel tag itu di **RUANG LULUS > Pengaturan > Kode Google Search Console**, simpan, lalu klik **Verify** di Google.
4. Di menu **Sitemaps** Search Console, kirim `wp-sitemap.xml`.
5. Tulis materi di **Materi > Tulis materi**. Satu materi menjawab satu pertanyaan calon peserta, misalnya cara menghitung nilai SKD, dan mencantumkan sumber resminya.
6. Judul dan deskripsi Google untuk kategori diubah di **RUANG LULUS > Kategori Ujian**.

Situs di Local tidak bisa ditemukan Google. Peringkat bergantung pada isi, persaingan kata kunci, dan waktu, sehingga tidak ada yang bisa menjaminnya.
