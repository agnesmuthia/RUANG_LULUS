# Pojok Ilmu dan Pesan Masuk

## Menulis di Pojok Ilmu

1. Masuk ke wp-admin, klik **Pojok Ilmu > Tulis baru**.
2. Isi judul, lalu ganti teks abu-abu dengan tulisanmu. Teks abu-abu yang tidak diisi tidak tampil di situs.
3. Di panel kanan, buka tab **Tulisan**, lalu atur:
   - **Rubrik**: centang Sejarah, Fakta Unik, atau Materi Pelajaran.
   - **Kategori Ujian**: centang materi yang cocok, misalnya Pancasila atau Numerik.
   - **Gambar utama**: boleh dikosongkan. Pakai gambar milik sendiri atau yang lisensinya mengizinkan.
   - **Excerpt**: satu atau dua kalimat ringkasan untuk kartu dan Google.
4. Tulis sumbernya di bagian akhir.
5. Klik **Save draft** untuk menyimpan dulu, atau **Publish** dua kali untuk menerbitkan.

Dua draf contoh sudah ada di **Pojok Ilmu > Semua tulisan**. Periksa isi dan sumbernya, ubah seperlunya, lalu terbitkan atau hapus.

## Materi setelah simulasi

Tulisan yang **Kategori Ujian**-nya dicentang tampil di halaman hasil simulasi dan latihan ujian itu, pada bagian **Pelajari setelah ini**. Paling banyak tiga tulisan, dimulai dari materi yang nilai siswanya paling rendah. Mencentang CPNS saja membuat tulisan cocok untuk semua simulasi CPNS, tetapi urutannya setelah tulisan yang lebih khusus.

## Pesan ke pengembang

Pengunjung dan siswa memakai halaman **Hubungi kami** (`/kontak/`). Mereka memilih perihalnya: minta contoh soal, menyampaikan keluhan, atau bertanya dan memberi saran. Tautannya ada di kaki situs, menu HP, halaman Simulasi, dan dasbor siswa.

Pesan disimpan di **RUANG LULUS > Pesan Masuk**, lalu dikirim ke email pengelola. Judul emailnya dimulai dengan perihal, misalnya "Keluhan: CPNS". Bila email gagal terkirim, pesannya tetap ada di daftar itu. Klik alamat email pengirim untuk membalas, lalu **Tandai selesai**.

Email tujuan diatur di **RUANG LULUS > Pengaturan > Email penerima pesan**. Bila kosong, dipakai email administrator WordPress. Alamat ini tidak tampil di situs. Jangan menuliskannya di kode, karena repo ini publik.

Di Local, email tidak benar-benar keluar dari komputer. Buka aplikasi Local, pilih situsnya, tab **Tools**, lalu **Mailpit** untuk melihatnya. Setelah situs online, pengiriman email perlu diatur dan diuji di hosting.

Yang disimpan hanya perihal, ujian, isi pesan, dan email balasan bila diisi. Untuk siswa yang sudah masuk, email akunnya diisikan lebih dulu dan boleh dihapus. Nama dan alamat IP tidak disimpan pada pesan, dan pesan terhapus otomatis setelah 180 hari. Pencegah spam: kolom jebakan, larangan tautan ke situs lain, serta batas 10 pesan per jam dari satu jaringan dan 50 email per hari.

Bila Kebijakan Privasi sudah dibuat sebelum versi 0.3.1, tambahkan sendiri kalimat ini pada bagian **Data yang kami simpan**:

> Pesan lewat halaman Hubungi kami, termasuk keluhan dan permintaan soal: isi pesan dan, bila diisi, email untuk balasan. Dihapus otomatis setelah 180 hari.
