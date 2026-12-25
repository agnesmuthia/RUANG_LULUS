# XP, lencana, tantangan, dan papan peringkat

Tersedia sejak versi 0.12.0. Setelah `Git: Pull`, dua halaman baru dibuat otomatis: `/pencapaian/` dan `/papan-peringkat/`. Keduanya hanya bisa dibuka setelah masuk.

## XP dan level

| Kegiatan | XP |
|---|---|
| Soal yang baru pertama kali dijawab | 2 sampai 12, sesuai skornya |
| Mengulang soal setelah sedikitnya sehari | 0 sampai 2 |
| Mengulang soal di hari yang sama | 0 |
| Simulasi yang sedikitnya 80% soalnya dijawab | bonus 50 |
| Tantangan harian | bonus 20 |
| Tantangan mingguan dan khusus Pro | bonus 60 |

Level 2 mulai di 100 XP, level 3 di 300, level 4 di 600, dan seterusnya. Latihan dari sebelum versi ini ikut dihitung saat pemilik akun membuka dasbornya. XP dihitung server dari jawaban yang tersimpan, dan satu sesi hanya bisa menghasilkan XP satu kali.

## Tantangan

- **Harian** (5 soal) dan **mingguan** (20 soal) terbuka untuk semua akun dan tidak memotong kuota latihan gratis.
- **Khusus Pro** berisi 10 soal Advanced dan Expert, berganti setiap Senin.
- Soalnya diambil dari soal terbit yang boleh dibuka tingkat langganan itu. Soal SKB tidak ikut.
- Satu tantangan hanya bisa dikerjakan sekali per periode. Hari dan pekan mengikuti zona waktu situs (**Settings > General > Timezone**).

## Papan peringkat

- Member harus menekan **Ikut papan peringkat**. Tanpa itu, mereka tidak tampil.
- Yang terlihat hanya nama samaran buatan sistem, avatar satwa, dan XP pekan ini. Nama asli, email, umur, dan nilai tidak pernah ditampilkan.
- Hanya 20 teratas yang tampil. Posisi di luar itu tidak diumumkan kepada siapa pun.
- Papan kosong lagi setiap Senin. Member Pro punya papan tambahan khusus Pro.
- Akun tim (yang bisa melihat bank soal) tidak bisa ikut.

Di wp-admin, **RUANG LULUS > Papan Peringkat** menampilkan 100 teratas beserta nama akunnya, dan bisa menyembunyikan akun yang mencurigakan. Untuk menutup papan bagi semua orang, hapus centang di **RUANG LULUS > Pengaturan > Papan peringkat**.

## Yang perlu kamu tambahkan sendiri

Halaman Kebijakan Privasi yang sudah kamu terbitkan tidak diubah otomatis. Tambahkan kalimat ini di bagian "Untuk apa data dipakai":

> Papan peringkat hanya berisi pengguna yang memilih ikut, dengan nama samaran, avatar, dan poin latihannya.

## Mencobanya

1. Masuk dengan akun member, bukan akun admin.
2. Buka **Dasbor**, lalu mulai **Tantangan harian**.
3. Di halaman hasil, lihat XP dan lencana pertama.
4. Buka **Peringkat**, lalu tekan **Ikut papan peringkat**.
