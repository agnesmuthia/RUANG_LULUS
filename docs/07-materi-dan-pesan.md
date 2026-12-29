# Materi, Paket Langganan, dan Pesan Masuk

## Halaman Materi

Alamatnya `/materi/`. Pengunjung memilih ujian (CPNS, PPPK, OSN, TNI/Polri, TKA, LPDP, IELTS), lalu bidangnya, misalnya TWK. Semua materi bidang itu langsung tampil di satu halaman. Isi yang sama tampil di halaman bidangnya, misalnya `/ruang/asn/cpns/twk/`.

Halaman ujian seperti `/ruang/asn/cpns/` juga dimulai dengan materi: pengantar dan pilihan TWK, TIU, TKP. Simulasi gratis dan paket soal ada di bawahnya. Pengantar adalah materi yang hanya dicentang pada ujiannya, bukan pada bidangnya.

Pojok Ilmu sudah menjadi bagian ini. Alamat lama `/pojok-ilmu/` diarahkan ke `/materi/`. Rubrik Sejarah dan Fakta Unik dihapus. Tulisan yang sudah terbit di dua rubrik itu berubah menjadi draf di **Materi > Semua materi**, tidak terhapus.

## Memasukkan materi dari file

1. Buka **Materi > Impor materi**, pilih file ZIP, lalu klik **Impor**. Semua materi masuk sebagai draf.
2. Buka **Materi > Semua materi**, klik judulnya, lalu **Preview** untuk membacanya.
3. Setelah isinya benar, terbitkan. Untuk banyak sekaligus: centang materinya, pilih **Edit** di Bulk actions, klik **Apply**, ubah **Status** menjadi **Published**, lalu klik **Update**.

ZIP berisi `materi.csv` dan satu HTML per materi. Kolomnya `kode`, `judul`, `ringkasan`, `kategori`, `urutan`, `akses` (`gratis` atau `member`), dan `file`. Mengimpor kode yang sama memperbarui materinya dan mengembalikannya menjadi draf.

## Menulis sendiri dan mengatur bagian yang terkunci

Semua materi sekarang gratis dan terbuka penuh untuk semua orang, kecuali **SKB CPNS** yang khusus Premium dan Pro. Pengunjung dan akun gratis hanya melihat judul dan ringkasan materi SKB, apa pun isi kolom `akses` saat diimpor. Aturan SKB bisa dimatikan di **RUANG LULUS > Pengaturan**. Batas di langkah 3 baru berlaku bila **RUANG LULUS > Pengaturan > Buka semua materi untuk semua orang** dimatikan.

### Susunan materi SKB guru

Materi SKB disusun per jabatan. Jabatan Guru berisi Pengantar, **Pedagogik** untuk semua guru (lima kelompok), lalu 26 mata pelajaran. Mata pelajaran muncul sebagai pilihan begitu materinya terbit. Sebelum itu namanya tertulis di daftar "sedang disiapkan".

Di `materi.csv`, kolom `kategori` diisi jalurnya, misalnya `asn/cpns/skb/guru/matematika` atau `asn/cpns/skb/guru/pedagogik/asesmen`. Materi yang ditaruh langsung di `asn/cpns/skb/guru` tampil di Pengantar.

Untuk membagi satu mata pelajaran menjadi beberapa bagian, buat subkategori di bawahnya lewat **RUANG LULUS > Kategori Ujian**. Nama subkategori menjadi judul kelompok. Semua isi di bawah SKB otomatis khusus Premium dan Pro.

### Materi SKB jabatan lain

Sejak versi 0.16.3 ada jabatan **Polisi Kehutanan Pemula** dengan kategori `asn/cpns/skb/polisi-kehutanan-pemula`. Jabatan ini tidak dibagi lagi, jadi semua materinya langsung tampil di satu halaman. Pilihan jabatan muncul di atas materi SKB.

Versi 0.17.1 menambah delapan jabatan dengan pola yang sama. Isi kolom `kategori` di `materi.csv`:

| Jabatan | Kategori |
| --- | --- |
| Pengaman Pemasyarakatan Pemula | `asn/cpns/skb/pengaman-pemasyarakatan-pemula` |
| Statistisi Ahli Pertama | `asn/cpns/skb/statistisi-ahli-pertama` |
| Pengolah Data dan Informasi | `asn/cpns/skb/pengolah-data-dan-informasi` |
| Analis Hak Asasi Manusia Ahli Pertama | `asn/cpns/skb/analis-hak-asasi-manusia-ahli-pertama` |
| Penyuluh Pertanian Ahli Pertama | `asn/cpns/skb/penyuluh-pertanian-ahli-pertama` |
| Dosen Asisten Ahli | `asn/cpns/skb/dosen-asisten-ahli` |
| Auditor Ahli Pertama | `asn/cpns/skb/auditor-ahli-pertama` |
| Penelaah Teknis Kebijakan | `asn/cpns/skb/penelaah-teknis-kebijakan` |

Jabatan baru muncul di pilihan setelah materinya terbit.

1. **Materi > Tulis materi**, isi judul dan isinya. Teks abu-abu yang tidak diisi tidak tampil.
2. Di panel kanan, centang **Kategori Ujian**, misalnya Pancasila. Tanpa kategori, materinya tidak muncul di halaman Materi.
3. Atur batas bacanya:
   - Terbuka semua: tidak perlu melakukan apa-apa.
   - Terbuka sebagian: sisipkan blok **More** di batasnya. Isi setelah blok itu hanya untuk member.
   - Terkunci semua: centang **Khusus member** di kotak **Akses**.
4. Tulis sumbernya di bagian akhir, lalu **Publish**.

Bila batasnya berlaku, bagian terkunci tidak dikirim ke browser pengunjung, jadi tidak bisa dibuka lewat kode halaman, RSS, atau REST API. Admin dan editor selalu melihat semuanya. Untuk melihat tampilan pengunjung, buka situsnya di jendela Incognito.

Materi juga tampil di halaman hasil latihan pada bagian **Pelajari setelah ini**, dimulai dari materi yang nilai siswanya paling rendah.

## Paket langganan

Perbandingan Gratis, Premium, dan Pro tampil di beranda dan di halaman Materi. Harganya diubah di **RUANG LULUS > Paket Langganan**.

| Paket | Per bulan | Per tahun | Berlaku untuk |
|---|---|---|---|
| Premium | Rp35.000 | Rp99.000 | Satu ujian pilihan siswa |
| Pro | Rp59.000 | Rp149.000 | Semua ujian |

Tanda **Segera hadir** pada manfaat yang bergantung pada isi hilang sendiri setelah paket soal atau materinya terbit. Pembelian dibuka lewat menu Pembayaran (`09-pembayaran.md`). Untuk hadiah atau uji coba, akses member diberikan lewat **RUANG LULUS > Akun Member > Atur akses**.

## Ruang OSN

OSN SD, SMP, dan SMA masing-masing punya OSN-K, OSN-P, OSN Nasional, dan bidang lombanya. Paket pertama terbuka separuh: di **RUANG LULUS > Simulasi > Ubah**, isi **Soal pertama yang gratis**. Sisanya terbuka untuk member.

Soal boleh berupa isian singkat (`tipe` berisi `isian`, jawabannya di `kunci_isian`, dipisah tanda `|`). Tulisan kecil di bawah nomor soal diambil dari kolom `label_asal`.

## Pesan ke pengembang

Pengunjung dan siswa memakai halaman **Hubungi kami** (`/kontak/`). Mereka memilih perihalnya: minta contoh soal, melaporkan soal keliru, menyampaikan keluhan, atau bertanya dan memberi saran. Tautannya ada di kaki situs, menu HP, halaman Simulasi, dan dasbor siswa.

Pesan disimpan di **RUANG LULUS > Pesan Masuk**, lalu dikirim ke email pengelola. Judul emailnya dimulai dengan perihal, misalnya "Keluhan: CPNS". Bila email gagal terkirim, pesannya tetap ada di daftar itu. Klik alamat email pengirim untuk membalas, lalu **Tandai selesai**.

Email tujuan diatur di **RUANG LULUS > Pengaturan > Email penerima pesan**. Bila kosong, dipakai email administrator WordPress. Alamat ini tidak tampil di situs. Jangan menuliskannya di kode, karena repo ini publik.

Di Local, email tidak benar-benar keluar dari komputer. Buka aplikasi Local, pilih situsnya, tab **Tools**, lalu **Mailpit** untuk melihatnya. Setelah situs online, pengiriman email perlu diatur dan diuji di hosting.

Yang disimpan hanya perihal, ujian, isi pesan, dan email balasan bila diisi. Untuk siswa yang sudah masuk, email akunnya diisikan lebih dulu dan boleh dihapus. Nama dan alamat IP tidak disimpan pada pesan, dan pesan terhapus otomatis setelah 180 hari. Pencegah spam: kolom jebakan, larangan tautan ke situs lain, serta batas 10 pesan per jam dari satu jaringan dan 50 email per hari.

Bila Kebijakan Privasi sudah dibuat sebelum versi 0.3.1, tambahkan sendiri kalimat ini pada bagian **Data yang kami simpan**:

> Pesan lewat halaman Hubungi kami, termasuk keluhan dan permintaan soal: isi pesan dan, bila diisi, email untuk balasan. Dihapus otomatis setelah 180 hari.
