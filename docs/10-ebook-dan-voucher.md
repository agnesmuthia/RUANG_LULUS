# E-book dan voucher

## Menambah e-book

1. Di wp-admin buka **RUANG LULUS > E-book**, lalu klik **Tambah e-book**.
2. Isi judul, ujian, ringkasan, deskripsi, dan daftar isi (satu bab per baris).
3. Isi harga. Angka 0 berarti gratis untuk semua akun.
4. Unggah file PDF atau EPUB, dan beberapa halaman contoh bila ada.
5. Pilih status **Terbit**, lalu simpan.

E-book terbit muncul di `/e-book/` dan di beranda. Bila belum ada sampul, situs membuatnya dari judul.

## Rak, jenis, dan artikel

Menu **E-book** di kepala situs membagi isi per ujian (pilihan **Untuk ujian**; tanpa pilihan masuk rak Umum) dan per **Jenis**: E-book, RPP dan perangkat ajar, atau Artikel. Kolom **Mata pelajaran atau topik** boleh dikosongkan.

Artikel boleh terbit tanpa file, asalkan ada tulisannya. Semua orang bisa membacanya. Untuk membagikan file gratis, unggah di **File** dengan harga 0: pengunduhnya harus daftar sebagai member. File yang disisipkan lewat **Add Media** ke dalam tulisan bisa diunduh siapa saja.

## Dua cara menjual

| Cara | Yang diisi | Yang terjadi |
|---|---|---|
| Di situs ini | Tautan Lynk.id dikosongkan | Pembeli memesan, membayar lewat transfer atau QRIS, lalu kamu menekan **Uang sudah masuk** di menu Pembayaran. E-book langsung ada di akunnya. |
| Lynk.id | Tautan Lynk.id diisi | Tombol beli membuka Lynk.id. Pembayaran dan filenya diurus Lynk.id. |

Dokumentasi API atau webhook resmi Lynk.id tidak kami temukan (dicek 25 Desember 2026), jadi pembelian di sana tidak tercatat otomatis di situs. Bila pembelinya juga ingin mengunduh dari situs, buka e-booknya di wp-admin dan masukkan email akunnya di bagian **Pemilik**.

## Keamanan file

- File disimpan di folder `ruang-lulus-privat` di luar folder situs, dengan nama acak. Di Local letaknya di samping folder `public`.
- Unduhan selalu lewat server. E-book gratis (harga 0) yang terbit boleh diunduh siapa saja tanpa akun; yang berbayar hanya setelah akunnya masuk dan kepemilikannya diperiksa. Batasnya 30 unduhan per hari per akun, dan 200 per alamat IP untuk tamu.
- Folder itu **tidak ikut** dalam cadangan plugin biasa. Salin sendiri saat pindah hosting, atau unggah ulang filenya. Menu E-book menandai file yang hilang.
- Ukuran unggahan mengikuti batas hosting (`upload_max_filesize` dan `post_max_size`).

## Voucher

Buka **RUANG LULUS > Voucher**. Tentukan kode, potongan (persen atau rupiah), berlaku untuk apa, kuota, dan masa berlakunya. Satu akun hanya bisa memakai satu voucher satu kali. Kuota dihitung dari pesanan yang lunas, sedang diperiksa, atau belum lewat batas bayar 48 jam.

## Diskon member

Di bawah daftar e-book ada persentase diskon untuk Premium dan Pro. Bawaannya 0. Setiap e-book juga bisa dibuka gratis untuk Pro selama paketnya aktif.

## File kode

- `src/Store/`: jenis konten, harga, file privat, kepemilikan, dan unduhan.
- `src/Vouchers/`: aturan voucher.
- `src/Payments/Checkout.php`: pesanan langganan dan e-book.
- `src/Admin/EbooksPage.php` dan `VouchersPage.php`: halaman wp-admin.
- Tema: `archive-rl_ebook.php`, `single-rl_ebook.php`, `inc/ebook.php`, `assets/css/ebook.css`.
- Uji: `tests/uji-toko.php` dan `tests/uji-toko.mjs`.
