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

/** Email wali dan tujuan belajar hanya tampil untuk pendaftar di bawah umur. Aturan sebenarnya tetap diperiksa server. */
const pasangFormDaftar = (form) => {
  const { birth_day: hari, birth_month: bulan, birth_year: tahun } = form.elements;
  const wali = form.querySelector('[data-rl-wali]');
  const inputWali = form.elements.guardian_email;
  const usiaDewasa = Number(form.dataset.usiaDewasa);

  const perbarui = () => {
    const lengkap = [hari, bulan, tahun].every((kolom) => kolom.value !== '');
    const dewasaPada = new Date(Number(tahun.value) + usiaDewasa, bulan.value - 1, hari.value);
    const anak = lengkap && dewasaPada > new Date();
    wali.classList.toggle('is-perlu', anak);
    wali.hidden = !anak;
    inputWali.required = anak;
    form.elements.goal.required = anak;
  };

  for (const kolom of [hari, bulan, tahun]) kolom.addEventListener('change', perbarui);
  perbarui();
};

/** Tombol untuk melihat kata sandi yang sedang diketik. Saat formulir dikirim, kata sandi disembunyikan lagi. */
const pasangLihatSandi = (input) => {
  const bungkus = document.createElement('div');
  const tombol = document.createElement('button');
  bungkus.className = 'rl-sandi';
  tombol.type = 'button';
  input.replaceWith(bungkus);
  bungkus.append(input, tombol);

  const tampilkan = (terlihat) => {
    input.type = terlihat ? 'text' : 'password';
    tombol.textContent = terlihat ? 'Sembunyikan' : 'Lihat';
    tombol.title = `${tombol.textContent} kata sandi`;
  };

  input.autocapitalize = 'none';
  input.spellcheck = false;
  tombol.addEventListener('click', () => tampilkan(input.type === 'password'));
  input.form.addEventListener('submit', () => tampilkan(false));
  tampilkan(false);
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

/** Di layar lebar, daftar terbuka begitu kursor mouse mengarah ke namanya. Layar sentuh dan papan ketik tetap memakai klik. */
const bukaDenganKursor = (daftar) => {
  let jeda;
  let olehKursor = false;

  daftar.addEventListener('pointerenter', (e) => {
    if (e.pointerType !== 'mouse') return;
    clearTimeout(jeda);
    olehKursor = true;
    daftar.open = true;
  });
  daftar.addEventListener('pointerleave', (e) => {
    if (e.pointerType !== 'mouse') return;
    // Jeda singkat, supaya daftarnya tidak hilang saat kursor sedikit meleset.
    jeda = setTimeout(() => {
      olehKursor = false;
      daftar.open = false;
    }, 180);
  });
  // Tanpa ini, klik mouse justru menutup daftar yang baru saja terbuka.
  daftar.querySelector('summary').addEventListener('click', (e) => {
    if (olehKursor && daftar.open && e.detail > 0) e.preventDefault();
  });
};

/** Menu yang terbuka ditutup saat pengunjung memilih isinya, mengeklik di luarnya, atau menekan Escape. */
const pasangMenu = (nav) => {
  const terbuka = () => [...nav.querySelectorAll('details[open]')];

  document.addEventListener('click', (e) => {
    // Tautan ke bagian lain di halaman yang sama tidak memuat ulang halaman, jadi menunya harus ditutup sendiri.
    const memilih = e.target.closest('.rl-nav details a') !== null;
    for (const menu of terbuka()) if (memilih || !menu.contains(e.target)) menu.open = false;
  });
  nav.querySelectorAll(':scope > ul .rl-turun').forEach(bukaDenganKursor);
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
document.querySelectorAll('.rl-isian input[type="password"]').forEach(pasangLihatSandi);
document.querySelectorAll('[data-rl-maks]').forEach(pasangPilihan);
