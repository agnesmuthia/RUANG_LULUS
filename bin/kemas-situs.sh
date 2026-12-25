#!/usr/bin/env bash
# Mengemas seluruh situs ke satu folder, untuk pindah ke hosting atau sebagai cadangan.
# Jalankan dari Site shell di Local.
#
#   bash bin/kemas-situs.sh                           cadangan, alamat situs tidak diubah
#   bash bin/kemas-situs.sh https://domainmu.com      siap diunggah ke domain itu
#
# Situs dan database di Local hanya dibaca. TUJUAN="/lokasi/folder" mengganti tempat hasilnya.
set -euo pipefail

gagal() { echo "GAGAL: $1" >&2; exit 1; }

akar="$(cd "$(dirname "$0")/.." && pwd)"
baru="${1:-}"
baru="${baru%/}"
[[ -z "$baru" || "$baru" =~ ^https?://[A-Za-z0-9.:-]+$ ]] || gagal "tulis alamat lengkap tanpa garis miring lagi, misalnya https://domainmu.com"
command -v wp >/dev/null || gagal "perintah wp tidak ada. Buka Local, klik Site shell, lalu ulangi di sana."
wp core is-installed 2>/dev/null || gagal "WordPress tidak ditemukan. Jalankan dari Site shell milik situs RUANG LULUS."

lama="$(wp option get home)"
lama="${lama%/}"
unggahan="$(wp eval 'echo wp_upload_dir()["basedir"];')"
privat="$(wp eval 'echo RuangLulus\Core\Store\PrivateFiles::folder();')"
[[ -d "$unggahan" && -d "$privat" ]] || gagal "folder uploads atau folder e-book tidak ditemukan."

hasil="${TUJUAN:-$HOME/Desktop}/ruang-lulus-$(date +%Y%m%d-%H%M%S)"
[[ "$hasil" != "$akar"/* ]] || gagal "jangan simpan di folder proyek, karena isinya bisa ikut terkirim ke GitHub."
mkdir -p "$hasil"
chmod 700 "$hasil"

echo "1/3 Database"
prefix="$(wp db prefix)"
# Dua tabel ini hanya berisi angka dan bisa sangat besar, jadi disalin langsung tanpa cari-ganti.
besar="${prefix}rl_attempts,${prefix}rl_attempt_answers"
# wp memperbaiki data PHP yang tersimpan sekaligus, yang rusak bila alamatnya diganti dengan cari-ganti biasa.
wp search-replace "$lama" "${baru:-$lama}" --all-tables-with-prefix --precise --skip-tables="$besar" --export="$hasil/database.mentah" --quiet
wp db export "$hasil/database.besar" --tables="$besar" --quiet
# MariaDB di sebagian hosting tidak mengenal urutan huruf bawaan MySQL 8.
sed 's/utf8mb4_0900_ai_ci/utf8mb4_unicode_520_ci/g' "$hasil/database.mentah" "$hasil/database.besar" > "$hasil/database.sql"
rm "$hasil/database.mentah" "$hasil/database.besar"
[[ "$(grep -c '^CREATE TABLE' "$hasil/database.sql")" -eq "$(wp db tables --all-tables-with-prefix | wc -l)" ]] || gagal "isi database tidak lengkap."

echo "2/3 Gambar dan e-book"
(cd "$(dirname "$unggahan")" && zip -qr -X "$hasil/uploads.zip" "$(basename "$unggahan")" -x '*.DS_Store')
(cd "$(dirname "$privat")" && zip -qr -X "$hasil/ruang-lulus-privat.zip" "$(basename "$privat")" -x '*.DS_Store')

echo "3/3 Plugin dan tema"
bash "$akar/bin/buat-zip.sh" "$hasil" >/dev/null
wp plugin list --status=active --field=name > "$hasil/plugin-aktif.txt"

echo
echo "Selesai: $hasil"
echo "Alamat situs di dalamnya: ${baru:-$lama}"
echo "Isinya memuat data akun dan soal. Jangan dibagikan dan jangan ditaruh di folder proyek."
