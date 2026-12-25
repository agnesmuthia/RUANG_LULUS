# Pindah ke hosting dan membuat cadangan

Panduan ini dipakai saat situs siap online. Kerjakan dari atas ke bawah. Situs di Local tidak berubah, jadi langkahnya aman diulang.

Harga dan menu Hostinger di bawah dicek 25 Desember 2026 dan bisa berubah.

## 1. Sebelum membeli hosting

Buka **wp-admin > RUANG LULUS**. Di "Daftar periksa sebelum diluncurkan", tiga hal ini harus sudah selesai:

- Kebijakan Privasi terbit, tanpa kurung siku yang belum diisi.
- Syarat Layanan terbit.
- Email bantuan terisi.

Lalu coba sendiri dengan akun member biasa: daftar, kerjakan Paket 1, lihat hasil, dan buka dasbor. Karena situs menerima anak di bawah 18 tahun, mintalah orang yang paham hukum membaca kedua halaman itu.

## 2. Yang dibutuhkan dari hosting

| Kebutuhan | Nilai |
|---|---|
| PHP | 8.4 atau lebih baru |
| Database | MySQL 8 atau MariaDB 10.6 ke atas |
| Cadangan | Harian |
| Lainnya | SSL gratis, Cron Job, SSH |

Di Hostinger, PHP 8.2 sampai 8.5 bisa dipilih, dan situs baru memakai 8.3. **Ganti dulu ke 8.4**, karena plugin menolak aktif di 8.3.

| Paket Hostinger | Harga promo per bulan | Perpanjangan per bulan | Cadangan | SSH |
|---|---|---|---|---|
| Single | Rp12.900 | Rp54.900 | Mingguan | Tidak ada |
| Premium | Rp24.900 | Rp84.900 | Mingguan | Ada |
| **Unlimited** | Rp38.900 | Rp121.900 | **Harian** | Ada |
| Pro | Rp116.900 | Rp310.900 | Harian | Ada |

Harga belum termasuk PPN. Harga promo berlaku bila membayar 48 bulan di muka. Harga untuk 12 bulan berbeda, jadi lihat angka totalnya sebelum membayar, juga harga perpanjangannya. Sumber: [harga Hostinger](https://www.hostinger.com/id/harga).

Saran: **Unlimited**, karena cadangannya harian. Begitu ada pembayaran member, kehilangan data satu minggu terlalu mahal.

## 3. Kemas situs dari Local

1. Di Local, jalankan situsnya, lalu klik **Site shell**.
2. Ketik perintah ini. Ganti lokasi folder proyek dan nama domainnya.

   ```bash
   bash ~/lokasi/RUANG_LULUS/bin/kemas-situs.sh https://domainmu.com
   ```

3. Di Desktop muncul folder `ruang-lulus-` diikuti tanggal. Isinya:

| File | Isi |
|---|---|
| `database.sql` | Semua halaman, soal, akun, dan pengaturan. Alamatnya sudah diganti ke domainmu |
| `uploads.zip` | Gambar |
| `ruang-lulus-privat.zip` | File e-book |
| `ruang-lulus-core.zip`, `ruang-lulus.zip` | Plugin dan tema |
| `plugin-aktif.txt` | Daftar plugin yang harus dipasang juga di hosting |

Jangan membagikan folder ini. Di dalamnya ada data akun, soal, dan kunci jawaban.

## 4. Pasang di hosting

1. Di hPanel, pasang **WordPress** baru di domainmu. Nyalakan **SSL**.
2. **PHP Configuration**: pilih **8.4**, klik **Update**.
3. Masuk ke wp-admin yang baru. **Plugins > Add New > Upload Plugin**, unggah `ruang-lulus-core.zip`, lalu **Activate**.
4. **Appearance > Themes > Add New > Upload Theme**, unggah `ruang-lulus.zip`, lalu **Activate**.
5. Pasang plugin lain yang tertulis di `plugin-aktif.txt`.
6. Di **File Manager**, buka `wp-config.php` dan cari baris `$table_prefix`. Nilainya harus `wp_`, sama seperti di Local. Bila berbeda, ubah menjadi `wp_`.
7. Di **Databases > phpMyAdmin**, buka database situs itu, hapus semua tabel bawaannya, lalu **Import** file `database.sql`. Lakukan ini hanya di situs yang baru dipasang dan masih kosong.
8. Di **File Manager**, buka `public_html/wp-content`, unggah `uploads.zip`, lalu **Extract** di situ.
9. Naik ke folder yang memuat `public_html`, unggah `ruang-lulus-privat.zip`, lalu **Extract** di situ. Jangan menaruhnya di dalam `public_html`, supaya e-book berbayar tidak bisa dibuka lewat alamat langsung.
10. Hapus semua zip dan file `.sql` yang diunggah.
11. Masuk ke wp-admin dengan email dan sandi yang dipakai di Local. Buka **Settings > Permalinks**, klik **Save Changes**.

Bila phpMyAdmin menolak karena `database.sql` terlalu besar, kompres menjadi `database.sql.gz` atau minta bantuan tim Hostinger untuk mengimpornya.

## 5. Atur setelah terpasang

**Keamanan.** Tambahkan di `wp-config.php`, tepat di atas tulisan `That's all, stop editing!`:

```php
define('DISALLOW_FILE_EDIT', true);
define('DISABLE_WP_CRON', true);
define('WP_DEBUG', false);
```

Bila `WP_DEBUG` sudah tertulis di file itu, ubah nilainya, jangan ditulis dua kali. Ganti sandi admin dengan yang panjang dan belum pernah dipakai.

**Jadwal otomatis.** Baris `DISABLE_WP_CRON` mematikan jadwal bawaan yang hanya berjalan saat ada pengunjung, jadi langkah ini wajib. Di hPanel, buka **Advanced > Cron Jobs**, pilih **Custom**, jadwalkan setiap 5 menit, lalu isi:

```bash
curl -s https://domainmu.com/wp-cron.php > /dev/null
```

Jadwal ini menutup ujian yang waktunya habis, mengirim laporan mingguan, menghapus akun yang tidak diverifikasi, dan menjalankan SEO harian.

**Email.** Pendaftaran bergantung pada email aktivasi. Buat alamat seperti `halo@domainmu.com` di hosting, pasang satu plugin SMTP, dan isi dengan data email itu. Sandinya hanya diisi di hosting, jangan di folder proyek. Lalu daftar dengan alamat Gmail dan pastikan emailnya masuk kotak masuk, bukan spam.

**Cache.** Halaman akun, ujian, hasil, dan langganan sudah meminta tidak disimpan cache. Setelah memperbarui versi, buka **Advanced > Cache Manager** lalu klik **Purge all**. Bila seorang member melihat data orang lain, matikan cache saat itu juga dan laporkan.

## 6. Coba sebelum diumumkan

- [ ] Buka situs dari HP dengan data seluler.
- [ ] Daftar akun baru sampai email aktivasinya masuk.
- [ ] Kerjakan Paket 1 sampai selesai dan cocokkan nilainya.
- [ ] Buka paket berbayar dengan akun gratis. Harus terkunci.
- [ ] Unduh e-book dengan akun yang membelinya, lalu buka alamat yang sama tanpa masuk. Harus ditolak.
- [ ] Buka **Tools > Site Health**. Tidak ada masalah kritis.
- [ ] Di RUANG LULUS, daftar periksanya selesai semua.

Hapus akun percobaan. Terakhir, buka **Settings > Reading**, hilangkan centang "Discourage search engines", lalu daftarkan situs di Search Console mengikuti [panduan SEO](08-seo-dan-iklan.md).

## 7. Cadangan

Hostinger membuat cadangan otomatis, tetapi simpan juga salinan di tempat lain. Kalau akun hostingnya bermasalah, cadangan di dalamnya ikut hilang.

| Kapan | Apa |
|---|---|
| Setiap hari | Otomatis oleh hosting |
| Setiap minggu | Unduh cadangan file dan database dari hPanel ke komputer atau hard disk |
| Sebelum memperbarui versi, plugin, atau WordPress | Buat cadangan baru dulu |

Tiga hal harus ada: **database**, folder **`wp-content/uploads`**, dan folder **`ruang-lulus-privat`**. Folder terakhir berada di luar `public_html`, jadi periksa apakah ikut. Bila tidak, unduh sendiri lewat File Manager.

Untuk mencadangkan situs di Local, jalankan `kemas-situs.sh` tanpa menulis domain.

**Uji cadangannya** sekali sebelum diluncurkan, lalu setiap tiga bulan: pulihkan ke situs percobaan, lalu pastikan soal, akun, dan e-booknya ada. Cadangan yang belum pernah dipulihkan belum tentu bisa dipakai.

## 8. Memperbarui versi setelah online

Sejak situs online, data yang benar ada di hosting. **Jangan mengimpor lagi `database.sql` dari Local**, karena akun dan pembayaran member akan tertimpa.

1. **Git: Pull** di VS Code, lalu coba di Local.
2. Di Terminal, dari folder proyek: `bash bin/buat-zip.sh ~/Desktop`.
3. Buat cadangan di hPanel.
4. Di wp-admin hosting, unggah `ruang-lulus-core.zip` lewat **Upload Plugin**, pilih **Replace current with uploaded**. Lakukan hal yang sama untuk tema.
5. Bersihkan cache, lalu coba satu latihan.

Soal dan materi baru diimpor langsung di wp-admin hosting.

## Kalau ada masalah

| Yang terlihat | Yang dilakukan |
|---|---|
| Plugin tidak bisa diaktifkan | PHP masih 8.3. Ganti ke 8.4 |
| "Error establishing a database connection" | Nama, pengguna, atau sandi database di `wp-config.php` keliru |
| WordPress meminta instalasi ulang | `$table_prefix` berbeda dengan awalan tabel di `database.sql` |
| Halaman selain beranda tidak ditemukan | **Settings > Permalinks**, klik **Save Changes** |
| Gambar soal tidak muncul | `uploads.zip` diekstrak di tempat yang salah. Harus menjadi `wp-content/uploads` |
| Menu E-book menandai file hilang | `ruang-lulus-privat` belum berada di sebelah `public_html` |
| Email aktivasi tidak datang | SMTP belum diatur. Periksa juga folder spam |

## Yang sudah diuji

Hasil `kemas-situs.sh` dipasang di WordPress baru dengan **MariaDB 10.11**, lalu halaman publik, dasbor member, dan wp-admin dibuka. Isinya 4.655 soal dan 550.785 jawaban, dan jumlahnya sama setelah pindah.

Belum diuji: Hostinger sungguhan, batas unggahnya, dan pengiriman email. Nama menu di sana bisa sedikit berbeda.

Sumber: [mengganti versi PHP](https://www.hostinger.com/support/1575755-how-to-change-the-php-version-of-your-hostinger-hosting-plan/), [Cron Job](https://www.hostinger.com/support/1583465-how-to-set-up-a-cron-job-at-hostinger/), [Cache Manager](https://docs.hostinger.com/websites/cache), [memindahkan situs](https://hostinger.com/support/4455931-how-to-migrate-a-website-to-hostinger/).
