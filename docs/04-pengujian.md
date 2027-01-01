# Pengujian

Jalankan hanya di situs uji. Semuanya membuat dan menghapus data.

## Aturan inti

Di Local, klik **Site shell**, lalu:

```bash
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-inti.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-ujian.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-pojok.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-osn.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-skb.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-seo.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-bayar.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-toko.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-belajar.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-pencapaian.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-bentuk.php
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-asisten.php
```

Yang diuji: pendaftaran, persetujuan wali, penghapusan akun, pembatas percobaan masuk, hak akses paket, statistik, dan sumber resmi. `uji-ujian.php` menguji impor, alur editorial, penilaian, batas akun gratis, dan pemisahan paket.

## Alur di browser

Butuh Node.js, Playwright, dan situs yang baru dipasang.

```bash
npm install playwright && npx playwright install chromium
ALAMAT=http://ruang-lulus.local EMAIL_LOG=/lokasi/log.jsonl ADMIN=admin SANDI=... node tests/uji-alur.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-ujian.mjs
ALAMAT=http://ruang-lulus.local EMAIL_LOG=/lokasi/log.jsonl ADMIN=admin SANDI=... node tests/uji-pojok.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-osn.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-bentuk.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-seo.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-iklan.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-tumbuh.mjs
ALAMAT=http://ruang-lulus.local node tests/uji-panduan.mjs
ALAMAT=http://ruang-lulus.local node tests/uji-menu.mjs
ALAMAT=http://ruang-lulus.local PRO=... GRATIS=... SANDI=... node tests/uji-belajar.mjs
ALAMAT=http://ruang-lulus.local PRO=... GRATIS=... SANDI=... node tests/uji-pencapaian.mjs
ALAMAT=http://ruang-lulus.local PRO=... GRATIS=... SANDI=... node tests/uji-asisten.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-bayar.mjs
ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-toko.mjs
```

`uji-seo.mjs` membutuhkan materi TWK yang sudah terbit. `uji-panduan.mjs` membutuhkan simulasi Paket 1 serta materi TWK, TIU, dan TKP yang sudah terbit.

`uji-ujian.mjs` membutuhkan bank soal yang masih kosong.

`EMAIL_LOG` adalah file berisi satu objek JSON per email keluar. Situs uji perlu mencatatnya lewat filter `pre_wp_mail`.

## Hasil terakhir

25 Desember 2026: semua lulus pada WordPress 7.2, PHP 8.4.29, MySQL 8.4.13, dan nginx 1.30, dengan plugin dan tema dipasang dari file zip. `uji-pojok` menguji materi, harga langganan, dan pesan masuk. `uji-osn` menguji isian singkat dan paket setengah gratis. `uji-coba.mjs` menguji simulasi singkat dan membutuhkan soal Paket 1 yang sudah terbit. Pembaruan 0.3.1 ke 0.4.0 lewat wp-admin juga diuji: halaman yang sudah diedit tetap utuh.

`uji-seo` menguji pemeriksaan harian, kabar ke mesin pencari dengan jawaban tiruan, impor Search Console, dan siapa yang melihat iklan.

`uji-panduan.mjs` (versi 0.8.0) menguji contoh soal, kisi-kisi, passing grade, dan kalkulator nilai SKD.

`uji-iklan` (versi 0.19.0) menguji kata kunci beranda, tautan iklan, asal pembelian, dan rumus simulasi bisnis. Versi browsernya membutuhkan minimal satu paket terbit dan situs yang belum punya iklan.

`uji-bayar` (versi 0.9.0) menguji pesanan, kode unik, konfirmasi, perpanjangan, dan masa habis. Versi browsernya membutuhkan simulasi Paket 1 dan 2 yang sudah terbit. Rekening dan QRIS-nya tiruan.

`uji-belajar` (versi 0.11.0) menguji soal tersimpan, perkembangan, jalur belajar, laporan, dan batas setiap paketnya. Versi browsernya membutuhkan Paket 1 dan materi CPNS yang sudah terbit, satu akun Pro, dan satu akun gratis yang belum pernah berlatih.

`uji-pencapaian` (versi 0.12.0) menguji XP, lencana, tantangan, avatar, dan papan peringkat, termasuk bahwa nama asli tidak ikut terkirim ke papan.

`uji-bentuk` (versi 0.13.0) menguji pilihan ganda kompleks, benar/salah per pernyataan, rekaman, dan nilai minus. Versi browsernya membutuhkan perintah `zip` dan hanya bisa dijalankan sekali di situs yang sama.

`uji-toko` (versi 0.10.0) menguji e-book, unduhan yang ditolak sebelum lunas, voucher, dan diskon member.

Belum diuji: pembayaran dengan rekening sungguhan, hosting asli, IndexNow dan AdSense sungguhan, pengiriman email sungguhan, dan plugin tambahan seperti Rank Math.

`uji-asisten` (versi 0.14.0) menguji hak akses, batas biaya, jatah harian, dan data yang dikirim, memakai penyedia tiruan tanpa internet dan tanpa biaya. Untuk versi browsernya, salin `tests/penyedia-ai-tiruan.php` ke `wp-content/mu-plugins/` di situs uji.

Versi 0.15.0: semua uji aturan inti juga lulus di MariaDB 10.11, dan situs hasil `bin/kemas-situs.sh` berjalan di sana.
