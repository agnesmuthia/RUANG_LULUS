# Database

Tabel dibuat otomatis saat plugin diaktifkan. Definisinya di `wp-content/plugins/ruang-lulus-core/src/Database/Schema.php`. Awalan `wp_` mengikuti pengaturan situs. Semua waktu disimpan dalam UTC.

| Tabel | Isi | Dipakai sejak |
|---|---|---|
| `wp_rl_sources` | Sumber resmi, tanggal dan pemeriksanya | Phase 1 |
| `wp_rl_guardian_consents` | Bukti persetujuan wali | Phase 1 |
| `wp_rl_rate_limits` | Pembatas percobaan masuk dan daftar | Phase 1 |
| `wp_rl_audit_log` | Catatan tindakan penting | Phase 1 |
| `wp_rl_questions` | Soal, pembahasan, tahun acuan, status verifikasi | Phase 2 |
| `wp_rl_question_options` | Opsi jawaban dan bobotnya | Phase 2 |
| `wp_rl_question_revisions` | Riwayat perubahan soal | Phase 2 |
| `wp_rl_exams` | Paket simulasi | Phase 2 |
| `wp_rl_exam_sections` | Subtes, jumlah soal, ambang batas | Phase 2 |
| `wp_rl_attempts` | Percobaan siswa dan nilainya | Phase 2 |
| `wp_rl_attempt_answers` | Jawaban per soal | Phase 2 |
| `wp_rl_requests` | Pesan masuk: permintaan contoh soal, keluhan, dan pertanyaan | Versi 0.3.0 |
| `wp_rl_plans` | Paket harga | Phase 3 |
| `wp_rl_plan_scopes` | Kategori yang dibuka sebuah paket | Phase 3 |
| `wp_rl_entitlements` | Masa akses member | Phase 2 |
| `wp_rl_orders` | Pesanan langganan dan e-book, voucher, jumlah bayar, dan statusnya | Versi 0.9.0 |
| `wp_rl_library` | E-book milik setiap akun | Versi 0.10.0 |
| `wp_rl_vouchers` | Voucher diskon | Versi 0.10.0 |
| `wp_rl_campaigns` | Iklan yang kamu pasang dan kodenya | Versi 0.19.0 |
| `wp_rl_campaign_days` | Pengunjung, pendaftar, dan biaya iklan per hari, tanpa data orangnya | Versi 0.19.0 |
| `wp_rl_traffic` | Jumlah kunjungan per saluran bagikan per hari | Versi 0.29.0 |
| `wp_rl_subscribers` | Email pelanggan newsletter | Versi 0.29.0 |
| `wp_rl_experience` | XP per pengerjaan, satu baris per sesi | Versi 0.12.0 |
| `wp_rl_badges` | Lencana yang didapat member | Versi 0.12.0 |
| `wp_rl_bookmarks` | Soal yang disimpan member | Versi 0.11.0 |
| `wp_rl_assistant_uses` | Pemakaian dan biaya asisten AI, tanpa isi pertanyaannya | Versi 0.14.0 |
| `wp_rl_assistant_answers` | Jawaban asisten yang bisa dipakai ulang, tanpa data siswa | Versi 0.14.0 |

Materi memakai jenis konten WordPress `rl_ilmu`. Harga langganan ada di tabel `plans`. Kategori ujian memakai taksonomi WordPress `rl_kategori`. Akun siswa memakai tabel pengguna WordPress. Kolom `packet` pada soal dan simulasi menghubungkan soal dengan paketnya.

## Mengubah struktur

1. Buat cadangan database.
2. Ubah `Schema.php`, lalu naikkan `VERSION`.
3. Buka wp-admin. Perubahan diterapkan otomatis.

`dbDelta` menambah tabel dan kolom, tetapi tidak menghapus kolom lama.
