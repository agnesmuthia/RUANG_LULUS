// Ringkasan pesanan mengikuti durasi yang dipilih.
// Harga yang berlaku tetap dihitung server saat pesanan dibuat.

const formulir = document.querySelector('[data-rl-pesan]');

const ringkas = () => {
  const durasi = formulir.querySelector('[name="durasi"]:checked');
  const ujian = formulir.querySelector('select[name="ujian"]');

  if (ujian) {
    formulir.querySelector('[data-ujian]').textContent = ujian.value ? ujian.selectedOptions[0].text : 'Belum dipilih';
  }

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
