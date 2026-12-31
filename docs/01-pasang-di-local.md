# Memasang RUANG LULUS di Local

Kebutuhan: situs Local dengan PHP 8.4, nginx, dan MySQL 8. Database sudah dibuat oleh Local. Tabel RUANG LULUS dibuat otomatis saat plugin diaktifkan.

## 1. Cadangkan dulu

Kalau situsnya sudah berisi sesuatu, klik kanan nama situs di Local, lalu **Export**. Situs yang baru dibuat boleh melewati langkah ini.

## 2. Pasang plugin, lalu tema

1. Di Local, klik **WP Admin** dan masuk.
2. **Plugins > Add Plugin > Upload Plugin**, pilih `ruang-lulus-core.zip`, klik **Install Now**, lalu **Activate**.
3. **Appearance > Themes > Add Theme > Upload Theme**, pilih `ruang-lulus.zip`, klik **Install Now**, lalu **Activate**.

Jangan mengekstrak zip. Di Mac, Safari kadang mengekstraknya sendiri. Kalau itu terjadi, klik kanan foldernya lalu **Compress**.

## 3. Siapkan situs

Buka menu **RUANG LULUS** di kiri.

1. Klik **Terapkan semua** di halaman Ringkasan.
2. Buka **RUANG LULUS > Pengaturan**, isi email bantuan dan nama pengelola, lalu simpan.
3. Buka **Pages**, lalu terbitkan **Kebijakan Privasi** dan **Syarat Layanan**. Di Local boleh diterbitkan untuk uji coba. Sebelum situs asli dibuka, lengkapi bagian dalam kurung siku dan minta ditinjau orang yang memahami hukum.

Pendaftaran siswa terkunci sampai kedua halaman itu terbit.

## 4. Coba

1. Klik **Open site** di Local. Beranda RUANG LULUS harus tampil.
2. Buka jendela Incognito, lalu daftar sebagai siswa di `/daftar/`.
3. Email dari situs lokal tidak dikirim sungguhan. Di Local, buka tab **Tools > Mailpit > Open Mailpit** untuk membaca email aktivasinya.
4. Klik tautan aktivasi, masukkan kata sandi, lalu pilih target ujian di dasbor.
5. Daftar sekali lagi dengan tanggal lahir di bawah 18 tahun. Kolom email wali akan muncul, isi dengan email lain. Pilih juga tujuan belajarnya. Orang tua menerima email berisi manfaat akun dan tautan persetujuan. Setelah setuju, akunnya langsung aktif: anak bisa masuk, dan juga menerima email berisi nama pengguna dan tautan ke halaman Masuk.

## Kalau ada masalah

| Yang terlihat | Yang dilakukan |
|---|---|
| "The package could not be installed" | Unggah file zip aslinya, bukan folder hasil ekstrak |
| Plugin menolak aktif karena versi PHP | Ganti PHP ke 8.4 di tab Overview Local |
| Halaman Daftar atau Ruang menampilkan 404 | **Settings > Permalinks**, klik **Save Changes** |
| Halaman Daftar mengatakan pendaftaran belum dibuka | Terbitkan Kebijakan Privasi dan Syarat Layanan |
| Layar putih atau "critical error" | Local > **Site folder** > `app/public/wp-config.php`, ubah `WP_DEBUG` menjadi `true`, muat ulang, lalu salin pesannya |

Menonaktifkan plugin tidak menghapus data. Cara memasang versi baru ada di [Panduan Phase 2](05-panduan-phase-2.md).
