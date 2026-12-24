# Pengujian

Jalankan hanya di situs uji. Keduanya membuat dan menghapus akun.

## Aturan inti

Di Local, klik **Site shell**, lalu:

```bash
RL_UJI=ya wp eval-file /lokasi/repo/tests/uji-inti.php
```

Yang diuji: pendaftaran, persetujuan wali, penghapusan akun, pembatas percobaan masuk, hak akses paket, statistik, dan sumber resmi.

## Alur di browser

Butuh Node.js, Playwright, dan situs yang baru dipasang.

```bash
npm install playwright && npx playwright install chromium
ALAMAT=http://ruang-lulus.local EMAIL_LOG=/lokasi/log.jsonl ADMIN=admin SANDI=... node tests/uji-alur.mjs
```

`EMAIL_LOG` adalah file berisi satu objek JSON per email keluar. Situs uji perlu mencatatnya lewat filter `pre_wp_mail`.

## Hasil terakhir

24 Desember 2026: semua lulus pada WordPress 7.2, PHP 8.4.29, MySQL 8.4.13, dan nginx 1.30, dengan plugin dan tema dipasang dari file zip.

Belum diuji: hosting asli, pengiriman email sungguhan, dan plugin tambahan seperti Rank Math.
