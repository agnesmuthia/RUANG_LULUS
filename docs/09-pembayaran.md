# Langganan dan pembayaran

Pembelian tertutup sampai pengelola membukanya. Tidak ada uang yang diproses oleh situs: pembeli membayar langsung ke rekening atau QRIS pengelola, lalu pengelola memeriksanya.

## Alur

1. Pembeli memilih Premium atau Pro, durasi 1 bulan atau 12 bulan, ujian (khusus Premium), dan cara bayar di `/langganan/`.
2. Situs membuat pesanan. Jumlah bayarnya adalah harga ditambah kode unik Rp1 sampai Rp999, supaya setiap transfer bisa dibedakan. Pesanan berlaku 48 jam.
3. Pembeli membayar, menulis nama pengirim, lalu menekan **Saya sudah membayar**. Ini belum membuka paket.
4. Pengelola mendapat email dan angka merah di **RUANG LULUS > Pembayaran**. Cocokkan jumlahnya dengan mutasi rekening.
5. **Uang sudah masuk** mengaktifkan paket dan mengirim email ke pembeli. **Belum ditemukan** mengabari pembeli supaya memeriksa lagi.

Memperpanjang paket yang sama menambah hari di belakang masa aktif yang tersisa. Setelah habis, akun kembali ke Gratis sendiri.

## Membuka pembelian

Di **RUANG LULUS > Pembayaran**:

1. Isi rekening atau unggah gambar QRIS. Data ini hanya ada di database situs, jangan ditulis di kode.
2. Ganti bagian **Paket berbayar** di Syarat Layanan dengan usulan yang tersedia di halaman itu.
3. Coba sendiri lewat **buka halaman pembayaran**. Selama tertutup, hanya pengelola yang melihatnya.
4. Centang **Buka pembelian untuk semua akun**. Situs menolak bila langkah 1 atau 2 belum selesai.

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
5. Masuk dengan akun penguji, tekan paket terkunci, pilih **Bayar otomatis (Midtrans)**. Selesaikan dengan simulator di https://simulator.sandbox.midtrans.com.

Paket hasil uji sungguh terbuka, karena itu Midtrans mode uji hanya terlihat oleh pengelola dan akun penguji. Cabut aksesnya di RUANG LULUS > Akun Member bila sudah selesai.

Sebelum menerima uang sungguhan: akun Midtrans disetujui untuk produksi, Server Key produksi diisi, **Mode produksi** dicentang, Syarat Layanan dan Kebijakan Privasi menyebut Midtrans, baru **Buka pembelian**.

Server Key disimpan di database situs, jadi ikut di dalam cadangan. Jangan bagikan file cadangan.
