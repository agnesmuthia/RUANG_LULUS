// Semua interaksi bersifat tambahan: tanpa JavaScript, tautan dan formulir tetap berfungsi.

const ambilData = () => {
  const wadah = document.getElementById('wp-script-module-data-rl-situs');
  return wadah ? JSON.parse(wadah.textContent) : {};
};

/** Saran ujian saat mengetik di kolom pencarian. */
const pasangPencarian = (form, alamatApi) => {
  const input = form.querySelector('input[type="search"]');
  const kotak = form.querySelector('.rl-hasil');
  let jeda;
  let permintaan;

  const tutup = () => { kotak.hidden = true; };

  const tampilkan = (daftar) => {
    if (daftar.length === 0) {
      const kosong = document.createElement('p');
      kosong.textContent = 'Ujian itu belum ada di daftar kami. Coba kata lain, misalnya TKA atau IELTS.';
      kotak.replaceChildren(kosong);
    } else {
      // textContent dipakai supaya nama kategori tidak pernah dibaca sebagai HTML.
      kotak.replaceChildren(...daftar.map(({ name, path, url }) => {
        const tautan = document.createElement('a');
        const keterangan = document.createElement('small');
        tautan.href = url;
        keterangan.textContent = path;
        tautan.append(name, ' ', keterangan);
        return tautan;
      }));
    }
    kotak.hidden = false;
  };

  const cari = async () => {
    const kata = input.value.trim();
    permintaan?.abort();

    if (kata.length < 2) {
      tutup();
      return;
    }

    permintaan = new AbortController();
    const url = new URL(alamatApi);
    url.searchParams.set('q', kata);

    try {
      const jawaban = await fetch(url, { signal: permintaan.signal });
      if (jawaban.ok) tampilkan(await jawaban.json());
    } catch (galat) {
      // Saran gagal dimuat bukan masalah besar: tombol Cari tetap membuka halaman hasil.
      if (galat.name !== 'AbortError') tutup();
    }
  };

  input.addEventListener('input', () => {
    clearTimeout(jeda);
    jeda = setTimeout(cari, 200);
  });
  form.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') tutup();
  });
  form.addEventListener('focusout', (e) => {
    if (!form.contains(e.relatedTarget)) tutup();
  });
};

/** Contoh soal di beranda: jawaban benar membuka pintu. */
const pasangContohSoal = (adegan) => {
  const [salah, benar] = adegan.querySelectorAll('.rl-umpan');

  for (const tombol of adegan.querySelectorAll('.rl-opsi button')) {
    tombol.addEventListener('click', () => {
      const tepat = 'benar' in tombol.dataset;
      tombol.classList.add(tepat ? 'benar' : 'salah');
      if (tepat) adegan.classList.add('buka');

      const terbuka = adegan.classList.contains('buka');
      salah.hidden = terbuka;
      benar.hidden = !terbuka;
    });
  }
};

/** Kolom email wali hanya tampil untuk pendaftar di bawah umur. Aturan sebenarnya tetap diperiksa server. */
const pasangFormDaftar = (form) => {
  const lahir = form.elements.birth_date;
  const wali = form.querySelector('[data-rl-wali]');
  const inputWali = form.elements.guardian_email;
  const usiaDewasa = Number(form.dataset.usiaDewasa);

  const perbarui = () => {
    const [tahun, bulan, hari] = lahir.value.split('-').map(Number);
    const dewasaPada = new Date(tahun + usiaDewasa, bulan - 1, hari);
    const anak = lahir.value !== '' && dewasaPada > new Date();
    wali.hidden = !anak;
    inputWali.required = anak;
  };

  lahir.addEventListener('input', perbarui);
  perbarui();
};

/** Membatasi jumlah target ujian yang bisa dicentang. */
const pasangPilihan = (kelompok) => {
  const batas = Number(kelompok.dataset.rlMaks);
  const kotak = [...kelompok.querySelectorAll('input[type="checkbox"]')];

  const perbarui = () => {
    const penuh = kotak.filter((k) => k.checked).length >= batas;
    for (const k of kotak) k.disabled = penuh && !k.checked;
  };

  kelompok.addEventListener('change', perbarui);
  perbarui();
};

/** Menu yang terbuka ditutup saat pengunjung mengeklik di luarnya atau menekan Escape. */
const pasangMenu = (nav) => {
  const terbuka = () => [...nav.querySelectorAll('details[open]')];

  document.addEventListener('click', (e) => {
    for (const menu of terbuka()) if (!menu.contains(e.target)) menu.open = false;
  });
  nav.addEventListener('keydown', (e) => {
    const menu = terbuka().at(-1);
    if (e.key !== 'Escape' || !menu) return;
    menu.open = false;
    menu.querySelector('summary').focus();
  });
};

const { cari } = ambilData();

if (cari) {
  document.querySelectorAll('[data-rl-cari]').forEach((form) => pasangPencarian(form, cari));
}
document.querySelectorAll('.rl-nav').forEach(pasangMenu);
document.querySelectorAll('.rl-adegan').forEach(pasangContohSoal);
document.querySelectorAll('[data-rl-daftar]').forEach(pasangFormDaftar);
document.querySelectorAll('[data-rl-maks]').forEach(pasangPilihan);
