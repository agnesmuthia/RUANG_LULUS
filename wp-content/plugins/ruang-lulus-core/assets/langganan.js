// Ringkasan pesanan mengikuti durasi yang dipilih, dan tombol salin di halaman pembayaran.
// Harga yang berlaku tetap dihitung server saat pesanan dibuat.

const formulir = document.querySelector('[data-rl-pesan]');

const ringkas = () => {
  const durasi = formulir.querySelector('[name="durasi"]:checked');
  const ujian = formulir.querySelector('select[name="ujian"]');

  if (ujian) {
    formulir.querySelector('[data-ujian]').textContent = ujian.value ? ujian.selectedOptions[0].text : 'Belum dipilih';
  }

  const cara = formulir.querySelector('[name="cara"]:checked');

  formulir.querySelectorAll('[data-unik]').forEach((baris) => {
    baris.hidden = cara?.value === 'midtrans';
  });

  if (durasi) {
    formulir.querySelector('[data-durasi]').textContent = durasi.dataset.nama;
    formulir.querySelector('[data-harga-pilihan]').textContent = durasi.dataset.harga;
    formulir.querySelector('dd[data-total]').textContent = durasi.dataset.total;
    const potongan = formulir.querySelector('dd[data-potongan]');

    if (potongan) {
      potongan.textContent = durasi.dataset.potongan;
    }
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
