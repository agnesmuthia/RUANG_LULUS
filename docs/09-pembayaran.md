# Langganan dan pembayaran

Pembelian tertutup sampai pengelola membukanya. Pembayaran hanya lewat Midtrans (sejak versi 0.23.0).

## Alur

1. Pembeli memilih Premium atau Pro dan durasi 1 bulan atau 12 bulan di `/langganan/`. Ujian terisi otomatis bila ia datang dari paket terkunci.
2. Situs membuat pesanan (berlaku 48 jam) dan membawa pembeli ke halaman Midtrans.
3. Setelah Midtrans memastikan uang masuk, paket aktif sendiri dan pembeli mendapat email.

Memperpanjang paket yang sama menambah hari di belakang masa aktif yang tersisa. Setelah habis, akun kembali ke Gratis sendiri.

Supaya Pro belum dijual, hapus centang **Tampilkan** pada kedua paket Pro di **RUANG LULUS > Paket Langganan**.

## Aturan

- Harga dibaca dari database saat pesanan dibuat, bukan dari formulir.
- Ujian yang belum punya paket member terbit tidak bisa dipilih.
- Pembeli di bawah 18 tahun mencentang izin orang tua atau wali.
- Akun yang dihapus tetap meninggalkan catatan uang masuk, tanpa nama dan tanpa akun.

## Paket terkunci (versi 0.22.0)

Akun gratis yang menekan paket terkunci selalu dibawa ke `/langganan/`: perbandingan Gratis, Premium, dan Pro, lalu pemesanan bila pembelian sudah bisa dipakai.

## Pembayaran otomatis lewat Midtrans

1. Daftar di https://dashboard.midtrans.com/register, lalu pilih lingkungan **Sandbox** (mode uji).
2. Salin **Server Key** dari Settings > Access Keys.
3. Di wp-admin buka RUANG LULUS > Pembayaran. Tempel Server Key, tulis email akun percobaan di **Akun penguji**, biarkan **Mode produksi** kosong, lalu **Simpan**.
4. Tempel **Payment Notification URL** yang tampil di halaman itu ke dasbor Midtrans (Settings > Payment > Notification URL).
5. Masuk dengan akun penguji, tekan paket terkunci, pilih **Bayar otomatis**. Selesaikan dengan simulator di https://simulator.sandbox.midtrans.com.

Paket hasil uji sungguh terbuka, karena itu Midtrans mode uji hanya terlihat oleh pengelola dan akun penguji. Cabut aksesnya di RUANG LULUS > Akun Member bila sudah selesai.

Sebelum menerima uang sungguhan: akun Midtrans disetujui untuk produksi, Server Key produksi diisi, **Mode produksi** dicentang, Syarat Layanan dan Kebijakan Privasi menyebut Midtrans, baru **Buka pembelian**.

Server Key disimpan di database situs, jadi ikut di dalam cadangan. Jangan bagikan file cadangan.
