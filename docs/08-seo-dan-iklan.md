# SEO Harian dan Iklan

## SEO Harian

Buka **RUANG LULUS > SEO Harian**, lalu klik **Nyalakan**. Klik **Matikan** kapan saja untuk menghentikannya. Ringkasannya juga tampil di **Dashboard**.

Setiap pagi mulai pukul 05.00 alat ini:

1. memeriksa semua halaman publik: deskripsi yang kosong, judul kembar atau terlalu panjang, materi tipis, gambar tanpa teks pengganti, kategori yang belum dibuka, dan materi yang setahun tidak diperbarui;
2. mengabarkan halaman baru, berubah, atau terhapus ke Bing dan mesin pencari lain lewat IndexNow;
3. memilih paling banyak tiga pekerjaan untuk hari itu.

Google tidak memakai IndexNow. Google membaca `/wp-sitemap.xml`, yang selalu dibuat otomatis, setelah situs terdaftar di Search Console.

Tidak ada layanan berbayar, artikel otomatis, atau tautan buatan. Google menganggap artikel massal dan tautan buatan sebagai spam. Tidak ada alat yang bisa menjamin peringkat satu.

### Yang dikerjakan setiap hari

Selesaikan daftar **Kerjakan hari ini**. Klik **Kerjakan** untuk langsung membuka halamannya, perbaiki, simpan, lalu klik **Periksa sekarang**.

- Deskripsi materi: buka materinya, isi panel **Excerpt**, 100 sampai 160 huruf.
- Judul dan deskripsi kategori: **Kategori Ujian**, klik kategorinya, isi Judul SEO dan Deskripsi SEO.

### Kata kunci di beranda

Tabel **Peta kata kunci** di SEO Harian menunjukkan kata yang diketik orang dan halaman yang menjawabnya. Beranda hanya menyebut ujian yang soalnya sudah terbit. Setiap kali kamu menerbitkan paket atau materi, judul beranda, deskripsi, dan daftar **Latihan soal dan simulasi ujian online** bertambah sendiri.

Beranda membawa kata umum seperti "latihan soal CPNS, TKA". Kata yang lebih khusus, misalnya "contoh soal TKA SD", dijawab halaman ujiannya, karena satu halaman sulit menang untuk semua kata sekaligus. Daftarnya ada di `wp-content/plugins/ruang-lulus-core/data/kata-kunci.php`.

### Setelah situs online

1. Di **Settings > Reading**, pastikan "Discourage search engines" tidak dicentang.
2. Daftar di [Search Console](https://search.google.com/search-console), pilih **URL prefix**, lalu cara verifikasi **HTML tag**. Tempel tag itu di **RUANG LULUS > Pengaturan**, simpan, lalu klik **Verify**.
3. Di menu **Sitemaps** Search Console, kirim `wp-sitemap.xml`.
4. Seminggu sekali, buka laporan **Performa**, klik **Ekspor**, **Download CSV**, lalu unggah ZIP-nya di **SEO Harian**. Kata kunci di posisi 4 sampai 20 akan tampil lengkap dengan sarannya.

Jadwal WordPress berjalan saat ada pengunjung. Bila halaman SEO Harian menulis "Jadwalnya terlewat", pasang Cron Job di panel hosting yang membuka `https://domainmu/wp-cron.php` setiap jam.

Bila Rank Math dipasang, judul dan deskripsi diurus Rank Math. Matikan salah satu IndexNow supaya tidak dikirim dua kali.

## Iklan

Bagian ini untuk iklan orang lain di situsmu (AdSense). Iklan yang kamu pasang sendiri ada di [panduan Hasil Iklan](16-hasil-iklan-dan-simulasi-bisnis.md).

Buka **RUANG LULUS > Iklan AdSense**. Bawaannya mati.

| Pembaca | Iklan |
|---|---|
| Pengunjung dan akun gratis 18 tahun ke atas | Paling banyak satu per halaman, di bawah isi materi |
| Premium dan Pro | Tidak ada |
| Siswa di bawah 18 tahun | Tidak ada |
| Halaman OSN SD dan TKA SD | Tidak ada |
| Beranda, simulasi, ujian, hasil, dan akun | Tidak ada |

Untuk melihat letaknya tanpa akun AdSense, centang **Tunjukkan letak iklan kepada tim saja**, lalu buka satu materi. Pengunjung tidak melihat kotak itu.

### Menyalakan AdSense

1. Pasang situs di hosting dengan domain sendiri dan HTTPS.
2. Salin teks di halaman Iklan ke Kebijakan Privasi, lalu terbitkan halamannya.
3. Daftar di [AdSense](https://adsense.google.com). Pemilik akunnya harus berusia 18 tahun ke atas.
4. Isi **Nomor penayang** di halaman Iklan, lalu simpan. Tanda pemilik situs dan `/ads.txt` dibuat otomatis. Di AdSense, pilih verifikasi **Meta tag** atau **Ads.txt**, lalu minta peninjauan.
5. Setelah disetujui, buat satu unit **Iklan display**, tempel kodenya di **Nomor unit iklan**, centang **Tampilkan iklan**, lalu simpan.

Biarkan **Iklan otomatis** di AdSense mati, dan jangan mengklik iklan di situs sendiri.

Iklannya selalu diminta tanpa personalisasi, karena PP Tunas melarang pemrofilan anak dan usia pengunjung tanpa akun tidak diketahui. Halaman SMP dan SMA juga memakai penanda usia AdSense (`data-tag-for-age-treatment`). Aturan ini ada di `src/Ads/`.

Manfaat "Bebas iklan" muncul sendiri di Premium dan Pro setelah iklan dinyalakan.

## Panduan SKD CPNS

Lima halaman ini dibuat otomatis saat plugin diperbarui ke 0.8.0, karena paling sering dicari calon peserta CPNS:

| Alamat | Isi |
|---|---|
| `/contoh-soal-twk-cpns/`, `/contoh-soal-tiu-cpns/`, `/contoh-soal-tkp-cpns/` | 15 contoh soal dengan kunci dan pembahasan |
| `/kisi-kisi-skd-cpns/` | Materi resmi, jumlah soal, dan waktu |
| `/passing-grade-skd-cpns/` | Batas nilai dan kalkulator |

- Contoh soalnya diambil dari simulasi singkat, yaitu soal Paket 1 yang gratis dan sudah terbit. Soal member tidak pernah tampil. Sebelum Paket 1 terbit, halamannya berisi pemberitahuan dan tidak masuk Google.
- Angka resmi hanya ada di satu file: `wp-content/plugins/ruang-lulus-core/data/skd-cpns.php`. Bila ada peraturan baru, ubah file itu dan tanggal `checked`.
- Tahun di judul halaman diubah lewat **Pages** di wp-admin. Jadwal SKD hilang sendiri setelah hari terakhirnya lewat.
- Tampilannya ada di `src/Guide/CivilGuide.php`, folder `templates/`, dan `assets/css/panduan.css` milik tema.
