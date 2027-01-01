// Menghitung dari saluran mana pengunjung datang. Yang dikirim hanya nama saluran dan jenis hitungannya.
const SEBULAN = 30 * 24 * 60 * 60 * 1000;
const url = new URLSearchParams(location.search);
const baru = /^[a-z]{1,10}$/.test(url.get('dari') ?? '') ? url.get('dari') : null;

// Penyimpanan bisa ditolak (mode penyamaran). Hitungannya tetap jalan, hanya tidak diingat.
const ingat = (toko, kunci, nilai) => {
  try {
    if (nilai === undefined) return toko.getItem(kunci);
    toko.setItem(kunci, nilai);
  } catch {}
  return null;
};

const kirim = (dari, jenis) => {
  const { alamat } = JSON.parse(document.getElementById('wp-script-module-data-rl-jejak').textContent);
  fetch(alamat, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ dari, jenis }) }).catch(() => {});
};

if (baru) {
  kirim(baru, 'kunjungan');
  ingat(sessionStorage, 'rl_dari', baru);

  const kunci = `rl_orang_${baru}`;
  if (Date.now() - Number(ingat(localStorage, kunci) ?? 0) > SEBULAN) {
    kirim(baru, 'orang');
    ingat(localStorage, kunci, String(Date.now()));
  }
}

// "Klik" berarti pengunjung dari saluran itu menekan tombol unduh, daftar, simulasi, atau langganan.
document.addEventListener('click', (event) => {
  const dari = baru ?? ingat(sessionStorage, 'rl_dari');
  const tautan = event.target.closest?.('a[href]');

  if (dari && tautan && /[?&]unduh=|\/(daftar|simulasi|langganan)\//.test(tautan.href)) {
    kirim(dari, 'klik');
  }
});

// Tombol salin tautan dan formulir newsletter.
document.addEventListener('click', async (event) => {
  const tombol = event.target.closest?.('[data-rl-salin]');
  if (!tombol) return;
  try {
    await navigator.clipboard.writeText(tombol.dataset.rlSalin);
    tombol.textContent = 'Tautan tersalin';
  } catch {
    window.prompt('Salin tautan ini:', tombol.dataset.rlSalin);
  }
});

document.addEventListener('submit', async (event) => {
  const form = event.target.closest?.('form[data-rl-kabar]');
  if (!form) return;
  event.preventDefault();
  const jawaban = form.querySelector('.rl-kabar-jawaban');
  const tombol = form.querySelector('button');
  const { kabar } = JSON.parse(document.getElementById('wp-script-module-data-rl-jejak').textContent);
  tombol.disabled = true;
  jawaban.textContent = 'Mengirim…';
  try {
    const hasil = await fetch(kabar, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: form.email.value, dewasa: form.dewasa.checked, situs: form.situs.value }),
    });
    jawaban.textContent = (await hasil.json()).pesan ?? 'Belum berhasil. Periksa alamat emailnya.';
    if (hasil.ok) form.reset();
  } catch {
    jawaban.textContent = 'Sambungan terputus. Coba lagi.';
  }
  tombol.disabled = false;
});
