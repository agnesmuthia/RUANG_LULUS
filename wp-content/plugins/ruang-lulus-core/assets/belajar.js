// Tombol simpan soal dan cetak laporan. Batas simpanan diperiksa server.

const wadah = document.getElementById('wp-script-module-data-rl-belajar');
const { api, nonce } = wadah ? JSON.parse(wadah.textContent) : {};

const ubah = async (tombol) => {
  const simpan = tombol.getAttribute('aria-pressed') !== 'true';
  const kabar = tombol.nextElementSibling;
  tombol.disabled = true;

  try {
    const jawaban = await fetch(api + tombol.dataset.rlSimpan, { method: simpan ? 'POST' : 'DELETE', headers: { 'X-WP-Nonce': nonce } });
    const { message } = await jawaban.json();
    if (!jawaban.ok) throw new Error(message);
    tombol.setAttribute('aria-pressed', String(simpan));
    tombol.textContent = simpan ? 'Tersimpan' : 'Simpan soal';
    kabar.textContent = '';
  } catch (galat) {
    kabar.textContent = galat instanceof TypeError ? 'Belum tersimpan. Periksa internetmu, lalu coba lagi.' : galat.message;
  } finally {
    tombol.disabled = false;
    tombol.focus();
  }
};

document.addEventListener('click', ({ target }) => {
  const simpan = target.closest('[data-rl-simpan]');
  if (simpan) ubah(simpan);
  if (target.closest('[data-rl-cetak]')) print();
});
