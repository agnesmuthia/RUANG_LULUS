#!/usr/bin/env bash
# Membuat file zip plugin dan tema yang siap diunggah lewat wp-admin.
# Pemakaian: bash bin/buat-zip.sh [folder tujuan]
set -euo pipefail

akar="$(cd "$(dirname "$0")/.." && pwd)"
tujuan="${1:-$akar/dist}"
mkdir -p "$tujuan"
tujuan="$(cd "$tujuan" && pwd)"

kemas() {
  rm -f "$tujuan/$2.zip"
  (cd "$akar/wp-content/$1" && zip -qr -X "$tujuan/$2.zip" "$2" -x '*.DS_Store')
  echo "$tujuan/$2.zip"
}

kemas plugins ruang-lulus-core
kemas themes ruang-lulus
