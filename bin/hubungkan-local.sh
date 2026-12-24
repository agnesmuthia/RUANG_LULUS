#!/usr/bin/env bash
# Menghubungkan plugin dan tema di folder proyek ini ke situs Local, supaya perubahan cukup ditarik lewat VS Code.
# Folder yang terpasang dipindahkan ke cadangan, tidak dihapus. Database, halaman, dan akun tidak disentuh.
#
#   bash bin/hubungkan-local.sh                     menghubungkan
#   bash bin/hubungkan-local.sh --batalkan          mengembalikan folder dari cadangan
#   SITUS="/lokasi/situs" bash bin/hubungkan-local.sh   bila folder situsnya berbeda
set -euo pipefail

proyek="$(cd "$(dirname "$0")/.." && pwd)"
situs="${SITUS:-$HOME/Local Sites/ruang-lulus}"
isi="$situs/app/public/wp-content"
cadangan="$situs/cadangan-kode"
bagian=(plugins/ruang-lulus-core themes/ruang-lulus)

if [ ! -d "$isi/plugins" ] || [ ! -d "$isi/themes" ]; then
  echo "Folder situs tidak ditemukan di: $situs"
  echo "Di Local, klik Site folder, lalu jalankan lagi dengan lokasi folder itu:"
  echo "SITUS=\"/lokasi/situs\" bash bin/hubungkan-local.sh"
  exit 1
fi

if [ "${1:-}" = "--batalkan" ]; then
  for nama in "${bagian[@]}"; do
    if [ ! -L "$isi/$nama" ]; then
      echo "Dilewati, tidak sedang terhubung: $nama"
    elif [ ! -d "$cadangan/$nama" ]; then
      echo "Dilewati, cadangannya tidak ada: $nama"
    else
      rm "$isi/$nama"
      mv "$cadangan/$nama" "$isi/$nama"
      echo "Dikembalikan: $nama"
    fi
  done
  exit 0
fi

for nama in "${bagian[@]}"; do
  if [ -L "$isi/$nama" ]; then
    ln -sfn "$proyek/wp-content/$nama" "$isi/$nama"
    echo "Sudah terhubung: $nama"
    continue
  fi

  if [ -d "$isi/$nama" ]; then
    tujuan="$cadangan/$nama"
    # Cadangan lama tidak ditimpa.
    [ -e "$tujuan" ] && mv "$tujuan" "$tujuan-$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$(dirname "$tujuan")"
    mv "$isi/$nama" "$tujuan"
    echo "Dicadangkan: $tujuan"
  fi

  ln -s "$proyek/wp-content/$nama" "$isi/$nama"
  echo "Terhubung: $nama"
done

echo "Selesai. Buka wp-admin, lalu menu RUANG LULUS."
