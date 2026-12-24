# Menerima perubahan lewat VS Code (Mac dan Local)

Cukup disiapkan satu kali. Setelah itu tidak perlu mengunduh atau mengunggah zip plugin dan tema.

## Persiapan, satu kali

1. Cadangkan situs: di Local, klik kanan nama situs, lalu **Export**.
2. Buka VS Code, tekan `Cmd+Shift+P`, ketik `Git: Clone`, tempel `https://github.com/agnesmuthia/RUANG_LULUS`, lalu pilih folder tujuan. Bila macOS menawarkan **command line developer tools**, klik **Install**, tunggu selesai, lalu ulangi.
3. Simpan folder proyek di folder utama akunmu, bukan di Documents, Desktop, atau Downloads. macOS membatasi akses aplikasi ke tiga folder itu, sehingga Local bisa gagal membaca kodenya. Bila terlanjur di Documents, buka **Terminal > New Terminal** di VS Code, lalu jalankan:

   ```bash
   mv ~/Documents/RUANG_LULUS ~/RUANG_LULUS
   ```

   Setelah itu pilih **File > Open Folder**, tekan `Cmd+Shift+H`, pilih `RUANG_LULUS`, lalu klik **Open**.
4. Di Terminal VS Code, jalankan:

   ```bash
   bash bin/hubungkan-local.sh
   ```

   Plugin dan tema yang terpasang dipindahkan ke `Local Sites/ruang-lulus/cadangan-kode`, lalu diganti dengan penghubung ke folder proyek. Halaman, akun, dan pengaturan ada di database, jadi tidak berubah.
5. Buka wp-admin, lalu menu **RUANG LULUS**.

## Setiap ada perubahan baru

1. Buka folder `RUANG_LULUS` di VS Code.
2. Tekan `Cmd+Shift+P`, ketik `Git: Pull`, tekan Enter.
3. Muat ulang situsnya.

## Yang perlu diingat

- Setelah terhubung, jangan lagi mengunggah zip plugin atau tema, dan jangan menekan **Delete** pada keduanya di wp-admin. WordPress bisa menghapus isi folder proyek.
- Mengubah file di folder proyek langsung mengubah situs. Bila **Git: Pull** menolak karena ada file yang diubah, jangan memilih Discard sebelum perubahannya disalin.
- Repo ini publik. Jangan menyimpan soal, kunci jawaban, atau sandi di folder proyek. File soal tetap diimpor lewat wp-admin.

## Kalau ada masalah

| Yang terlihat | Yang dilakukan |
|---|---|
| Folder situs tidak ditemukan | Di Local, klik **Site folder** untuk melihat lokasinya, lalu jalankan `SITUS="/lokasi/situs" bash bin/hubungkan-local.sh` |
| Plugin nonaktif setelah dihubungkan | **Plugins**, klik **Activate** pada RUANG LULUS Core |
| Ingin kembali seperti semula | `bash bin/hubungkan-local.sh --batalkan` |
