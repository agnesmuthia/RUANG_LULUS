# Artikel SEO dan Tumbuhkan pengunjung (versi 0.29.0)

Semuanya berjalan di situsmu sendiri, tanpa layanan berbayar dan tanpa tulisan buatan otomatis.

## Tulis artikel SEO

**RUANG LULUS > E-book > Tulis artikel SEO**.

1. Siapkan dulu satu e-book gratis: **Tambah e-book**, harga 0, unggah PDF, terbitkan. Ini umpannya.
2. Di penulis artikel, isi kata kunci dan judul, lalu klik **Isi kerangka artikel**.
3. Tulis isinya sampai **Daftar periksa SEO** hijau.
4. Sisipkan dua atau tiga tautan dari **Saran artikel terkait**.
5. **Terbitkan**. Di bawah artikel otomatis tampil kotak unduh e-book, tombol bagikan, formulir newsletter, dan artikel terkait.

## Tumbuhkan pengunjung

| Tab | Isinya |
|---|---|
| Bagikan | Teks siap salin untuk WhatsApp, Instagram, TikTok, Facebook, X, dan Threads, serta jumlah orang dan klik dari tiap saluran |
| Kalender 90 hari | Satu tugas per hari, bisa dicentang |
| Newsletter | Jumlah pelanggan, menulis dan mengirim email, unduh CSV |

Tautan yang dibagikan memakai `?dari=wa` dan sejenisnya. Yang disimpan hanya jumlah per hari: tanpa cookie, alamat IP, atau nama.

## Newsletter

Hanya untuk 18 tahun ke atas. Alamat baru aktif setelah pemiliknya menekan tombol di email konfirmasi, dan setiap kiriman punya tautan berhenti. Dikirim 20 email tiap 5 menit. Butuh SMTP yang berfungsi dan Cron Job (lihat [panduan hosting](15-hosting-dan-cadangan.md)). Batas kirim per hari ditentukan paket emailmu. Sebelum mengirim ke banyak orang, salin **Kalimat untuk Kebijakan Privasi** di tab Newsletter.

## Pemberitahuan mesin pencari

Artikel dan materi baru dikabarkan lewat IndexNow (Bing dan lainnya). Baru berjalan setelah **Discourage search engines** dimatikan. Google tidak memakai IndexNow.

Kode: `src/Growth/` (`SocialChannel`, `Traffic`, `ContentPlan`, `Newsletter`, `ArticleExtras`, `NewContent`), `src/Admin/VisitorsPage.php`, `src/Admin/ArticleWriterPage.php`.
