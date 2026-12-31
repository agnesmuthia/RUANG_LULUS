# Fitur Phase 1

Catatan saat Phase 1 selesai. Fitur berikutnya ada di [Panduan Phase 2](05-panduan-phase-2.md).

## Yang sudah berfungsi

- **Beranda, Semua Ruang, Tentang Kami**, dan halaman setiap kategori, dengan pencarian ujian.
- **Kategori**: 169 kategori dalam sembilan ruang. Statusnya: Sudah dibuka, Dibuka lebih dulu, Sedang disiapkan, atau Disembunyikan. Kategori yang belum dibuka tidak diindeks Google.
- **Akun siswa**: daftar dengan nama pengguna tanpa email (0.24.0; anak di bawah 18 tetap butuh email orang tua), kode pemulihan untuk lupa kata sandi, masuk, profil, target ujian (maksimal tiga), target harian, dan hapus akun.
- **Perlindungan anak**: siswa di bawah 18 tahun baru bisa masuk setelah wali setuju lewat email. Wali melihat manfaat akun dan tujuan belajar anaknya, lalu anak menerima email berisi nama pengguna dan tautan masuk. Kata sandi tidak pernah dikirim lewat email. Usia minimal diatur admin, tidak bisa di bawah 13.
- **Dasbor siswa**: membaca data latihan yang sebenarnya. Karena latihan belum ada, isinya masih keterangan kosong.
- **Admin**: Ringkasan, Kategori Ujian, Sumber Resmi, Siswa, Pengaturan.

## Hak akses

| Role | Bisa |
|---|---|
| Administrator | Semua |
| Editor | Artikel, kategori, sumber, soal, verifikasi materi |
| Question Manager | Soal dan sumber, tanpa memverifikasi soalnya sendiri |
| Customer Support | Melihat dan membantu siswa |
| Siswa | Dasbor dan profil sendiri, tanpa wp-admin |

Hak akses diperiksa di server.

## Yang sengaja belum ada

- Bank soal, latihan, dan simulasi: Phase 2. Tabelnya sudah tersedia, layarnya belum.
- Pembayaran dan pembelian paket: Phase 3.
- Contoh soal dan dasbor di beranda adalah ilustrasi, bukan data siswa.

## Yang harus diisi manusia

- Kebijakan Privasi dan Syarat Layanan masih draf, belum ditinjau ahli hukum.
- Alamat di **Sumber Resmi** perlu dibuka dan diperiksa satu per satu. Yang belum diperiksa tidak tampil ke pengunjung.

## Mengubah isi

| Yang diubah | Tempatnya |
|---|---|
| Teks Tentang Kami | Pages > Tentang Kami |
| Instagram, email, pengumuman | RUANG LULUS > Pengaturan |
| Nama, urutan, status kategori | RUANG LULUS > Kategori Ujian |
| Teks beranda | `wp-content/themes/ruang-lulus/template-parts/beranda/` |
| Warna, font, sudut | `wp-content/themes/ruang-lulus/assets/css/tokens.css` |
