// Tombol dan formulir asisten belajar. Hak akses, jatah, dan biayanya diperiksa server.

const wadah = document.getElementById('wp-script-module-data-rl-asisten');
const { api, nonce } = wadah ? JSON.parse(wadah.textContent) : {};
const versi = new Map();
const IKUTI = 'Dibuat AI dan bisa keliru. Bila berbeda dengan pembahasan, ikuti pembahasannya.';
const CATATAN = { jelaskan: IKUTI, kekeliruan: IKUTI, serupa: 'Soal latihan ini dibuat AI, bukan soal resmi. Kuncinya bisa keliru.' };

const elemen = (nama, teks = '', kelas = '') => Object.assign(document.createElement(nama), { textContent: teks, className: kelas });

const isiHtml = (html) => {
  // Disusun server dari teks yang sudah diamankan, hanya berisi p, ul, li, dan strong.
  const kotak = elemen('div');
  kotak.innerHTML = html;
  return kotak;
};

const tampilkan = (tempat, hasil, bantuan) => {
  const bagian = [isiHtml(hasil.isi)];

  if (hasil.kunci) {
    const kunci = elemen('details');
    kunci.append(elemen('summary', 'Lihat kunci'), isiHtml(hasil.kunci));
    bagian.push(kunci);
  }

  if (hasil.materi.length) {
    const daftar = elemen('ul');
    daftar.append(...hasil.materi.map(({ title, url }) => {
      const baris = elemen('li');
      baris.append(Object.assign(elemen('a', title), { href: url }));
      return baris;
    }));
    bagian.push(elemen('p', 'Pelajari di materi:'), daftar);
  }

  bagian.push(elemen('small', CATATAN[bantuan] ?? 'Dibuat AI dan bisa keliru. Pakai sebagai bahan pertimbangan.'));
  tempat.replaceChildren(...bagian);
};

const kirim = async (akar, tombol, data) => {
  const tempat = akar.querySelector('[data-jawab]');
  const semua = akar.querySelectorAll('button');
  semua.forEach((satu) => { satu.disabled = true; });
  tempat.replaceChildren(elemen('p', 'Asisten sedang menulis. Biasanya kurang dari satu menit.'));

  try {
    const jawaban = await fetch(api, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
      body: JSON.stringify(data),
    });
    const hasil = await jawaban.json();
    if (!jawaban.ok) throw new Error(hasil.message);
    tampilkan(tempat, hasil, data.bantuan);
    for (const sisa of document.querySelectorAll('[data-sisa]')) sisa.textContent = hasil.sisa;
    return hasil;
  } catch (galat) {
    const terputus = galat instanceof TypeError || galat instanceof SyntaxError;
    tempat.replaceChildren(elemen('p', terputus ? 'Belum terkirim. Periksa internetmu, lalu coba lagi.' : galat.message));
    return null;
  } finally {
    semua.forEach((satu) => { satu.disabled = false; });
    tombol.focus({ preventScroll: true });
  }
};

document.addEventListener('click', ({ target }) => {
  const tombol = target.closest('button[data-bantuan]');
  if (!tombol) return;

  const akar = tombol.closest('[data-rl-asisten]');
  const { bantuan } = tombol.dataset;
  const soal = Number(akar.dataset.soal);
  // Menekan "contoh serupa" lagi berarti meminta versi berikutnya.
  if (bantuan === 'serupa') versi.set(soal, (versi.get(soal) ?? 0) + 1);
  kirim(akar, tombol, { bantuan, soal, versi: versi.get(soal) ?? 1 });
});

document.addEventListener('submit', async (kejadian) => {
  const formulir = kejadian.target.closest('form[data-rl-asisten]');
  if (!formulir) return;

  kejadian.preventDefault();
  const { bantuan } = formulir.dataset;
  const isian = Object.fromEntries(new FormData(formulir));
  const tanya = formulir.querySelector('[data-tanya]');
  if (tanya?.textContent) isian.topik = tanya.textContent;
  if (isian.ujian) isian.ujian = Number(isian.ujian);

  const hasil = await kirim(formulir, formulir.querySelector('button'), { bantuan, ...isian });
  if (!hasil?.lanjutan) return;

  const lanjut = elemen('button', 'Jawab pertanyaan ini', 'rl-btn t');
  lanjut.type = 'button';
  lanjut.addEventListener('click', () => {
    tanya.textContent = hasil.lanjutan;
    formulir.elements.tulisan.value = '';
    formulir.querySelector('[data-jawab]').replaceChildren();
    formulir.elements.tulisan.focus();
  });
  formulir.querySelector('[data-jawab]').append(elemen('p', `Pertanyaan lanjutan: ${hasil.lanjutan}`), lanjut);
});

// Memilih pertanyaan dari daftar membatalkan pertanyaan lanjutan.
document.addEventListener('change', ({ target }) => {
  const tanya = target.closest('form[data-rl-asisten]')?.querySelector('[data-tanya]');
  if (tanya && target.name === 'topik') tanya.textContent = '';
});
