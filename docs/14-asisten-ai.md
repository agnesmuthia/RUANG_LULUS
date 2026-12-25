# Asisten belajar AI

Tersedia sejak versi 0.14.0 dan **mati** sampai kamu menyalakannya di **RUANG LULUS > Asisten AI**. Selama mati, tidak ada biaya, tidak ada data yang dikirim, dan member tidak melihat tombolnya.

## Yang bisa dilakukan

| Bantuan | Letaknya |
|---|---|
| Menjelaskan pembahasan dengan lebih mudah | Di bawah pembahasan soal |
| Menjelaskan kenapa jawaban keliru | Di bawah soal yang belum tepat |
| Membuat contoh soal serupa beserta kuncinya | Di bawah pembahasan soal |
| Menyarankan urutan materi dari hasil latihan | Halaman `/asisten/` |
| Latihan wawancara beasiswa dengan pertanyaan lanjutan | Halaman `/asisten/` |
| Umpan balik esai, tanpa menulis ulang esainya | Halaman `/asisten/` |

Hanya untuk member Pro. Soal bergambar dan bersuara belum didukung, jadi tombolnya tidak tampil di sana.

## Pengamannya

- **Biaya:** admin mengisi batas dolar per bulan. Biaya terbesar yang mungkin dipesan sebelum permintaan dikirim, jadi asisten berhenti sebelum batasnya terlewati.
- **Jatah:** bawaannya 10 pertanyaan per member per hari. Pertanyaan yang sama tentang soal yang sama memakai jawaban tersimpan dan tidak dibayar lagi.
- **Kunci soal:** hanya soal yang sesinya sudah selesai yang bisa ditanyakan. Diperiksa di server.
- **Data siswa:** nama akun, email, dan tanggal lahir tidak dikirim. Email, nomor panjang, dan nama akun di dalam esai dihapus dulu. Data diri lain yang ditulis siswa tidak selalu dikenali, jadi peringatannya tampil di halaman. Isi esai dan wawancara tidak disimpan situs.
- **Usia:** bawaannya 18 tahun ke atas.
- **Kebenaran:** setiap jawaban diberi keterangan bahwa isinya dibuat AI dan bisa keliru. Kunci dan pembahasan situs dijadikan pegangan, tautannya hanya ke materi yang terbit, dan tombol **Laporkan soal ini** ada di bawahnya.

## Biaya

Harga Claude per satu juta token, dicatat Desember 2026, sebelum pajak. Perkiraan memakai 1.500 token masuk dan 900 token keluar per jawaban, dan belum dicocokkan dengan pemakaian sungguhan.

| Model | Masuk | Keluar | Satu jawaban | 300 jawaban sebulan |
|---|---|---|---|---|
| `claude-opus-5-6` | $4 | $20 | $0,024 | $7,20 |
| `claude-sonnet-5-6` | $2 | $10 | $0,012 | $3,60 |
| `claude-haiku-5-5` | $0,10 | $0,50 | $0,0006 | $0,18 |

Paket Pro Rp59.000 per bulan, dan Rp149.000 per tahun berarti sekitar Rp12.400 per bulan. Member yang memakai seluruh jatahnya dengan Opus atau Sonnet bisa menghabiskan lebih dari itu. Haiku jauh lebih murah tetapi perlu dicoba dulu mutu penjelasannya. `claude-opus-5-6` juga mengharuskan data disimpan Anthropic selama 30 hari.

Pilihan lain:

- **Tanpa biaya:** biarkan mati. Pembahasan, jalur belajar, dan rekomendasi materi tetap berjalan.
- **Penyedia lain:** bisa dipakai bila ada plugin penghubungnya untuk WordPress, tanpa mengubah kode. Baca syarat usianya lebih dulu.
- **Google Gemini:** jangan dipakai. [Syarat API-nya](https://ai.google.dev/gemini-api/terms-archive/terms_10_07_25) (versi Oktober 2025 yang kami baca) melarang layanan yang mungkin dibuka orang di bawah 18 tahun, sedangkan situs ini juga untuk siswa.

Untuk Claude, layanan yang melayani anak wajib punya pengaman dan memberi tahu bahwa yang menjawab adalah AI. Baca [pedomannya](https://support.claude.com/en/articles/9307344-responsible-use-of-anthropic-s-models-guidelines-for-organizations-serving-minors) sebelum menurunkan batas usia.

## Menyalakan

1. **Plugins > Add New**, cari **AI Provider for Anthropic** buatan WordPress.org, pasang, lalu aktifkan.
2. Buat akun dan kunci API di platform.claude.com, isi saldo secukupnya, dan pasang batas pemakaian di sana.
3. Tempel kuncinya di **Settings > Connectors**. Jangan menaruhnya di kode, di GitHub, atau di chat.
4. Salin teks dari halaman Asisten AI ke Kebijakan Privasi, lalu ganti `[nama penyedia]` dan `[negara]`.
5. Isi model, harga, dan batas biaya. Simpan tanpa mencentang persetujuan, lalu tekan **Uji sambungan**.
6. Selagi masih mati, tombolnya hanya tampil untuk admin dan memakai saldo sungguhan. Coba beberapa soal sendiri. Bila sudah puas, centang persetujuannya dan simpan.

Untuk mematikan, hapus centangnya lalu simpan.

## Untuk pengembang

Kodenya di `src/Assistant/`. Hanya `ModelGateway.php` yang menghubungi layanan AI, lewat AI Client bawaan WordPress 7. Petunjuk untuk model ada di `AssistantTask.php`, bahannya di `Prompts.php`. Belum pernah diuji dengan kunci sungguhan: pengujiannya memakai penyedia tiruan di `tests/penyedia-ai-tiruan.php`.
