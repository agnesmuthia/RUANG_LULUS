// Ringkasan pesanan mengikuti durasi yang dipilih, dan tombol salin di halaman pembayaran.
// Harga yang berlaku tetap dihitung server saat pesanan dibuat.

const formulir = document.querySelector('[data-rl-pesan]');

const ringkas = () => {
  const durasi = formulir.querySelector('[name="durasi"]:checked');

  if (durasi) {
    formulir.querySelector('[data-durasi]').textContent = durasi.dataset.nama;
    formulir.querySelectorAll('[data-harga-pilihan]').forEach((tempat) => { tempat.textContent = durasi.dataset.harga; });
  }
};

if (formulir) {
  formulir.addEventListener('change', ringkas);
  // Browser bisa memulihkan pilihan lama saat pengunjung menekan tombol kembali.
  addEventListener('pageshow', ringkas);
}

// Papan klip hanya tersedia di alamat HTTPS atau localhost.
if (navigator.clipboard) {
  document.querySelectorAll('[data-salin]').forEach((tombol) => {
    const teks = tombol.textContent;
    tombol.hidden = false;
    tombol.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(tombol.dataset.salin);
        tombol.textContent = 'Tersalin';
      } catch {
        tombol.textContent = 'Salin manual, ya';
      }

      setTimeout(() => { tombol.textContent = teks; }, 2000);
    });
  });
}
