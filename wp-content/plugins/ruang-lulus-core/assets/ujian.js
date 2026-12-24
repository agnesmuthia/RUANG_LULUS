// Lembar ujian. Server tetap menjadi acuan waktu, kuota, dan nilai; file ini hanya mengurus tampilan.

const form = document.querySelector('[data-rl-ujian]');
const wadah = document.getElementById('wp-script-module-data-rl-ujian');

const mulai = ({ sesi, api, nonce, sisa, latihan }) => {
  const cari = (pilih) => form.querySelector(pilih);
  const soal = [...form.querySelectorAll('[data-soal]')];
  const nomor = new Map([...form.querySelectorAll('[data-ke]')].map((a) => [a.dataset.ke, a]));
  const kabar = cari('[data-kabar]');
  const maju = cari('[data-maju]');
  const mundur = cari('[data-mundur]');
  const panel = cari('.rl-ujian-panel');
  const bukaPanel = cari('[data-panel]');
  const dialog = cari('dialog');
  let aktif = 0;

  const umumkan = (teks) => {
    kabar.textContent = teks;
    kabar.hidden = teks === '';
  };

  const kirim = async (jalur, isi) => {
    const jawaban = await fetch(api + jalur, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
      body: JSON.stringify(isi),
    });
    const data = await jawaban.json().catch(() => ({}));

    if (!jawaban.ok) throw Object.assign(new Error(data.message ?? ''), { status: jawaban.status });
    return data;
  };

  const terpilih = (kotak) => kotak.querySelector('input[type="radio"]:checked');
  const tertulis = (kotak) => kotak.querySelector('.rl-ujian-isian input')?.value.trim() ?? '';
  const terisi = (kotak) => (latihan ? 'terkunci' in kotak.dataset : terpilih(kotak) !== null || tertulis(kotak) !== '');
  const ragu = (kotak) => kotak.querySelector('.rl-ujian-ragu input')?.checked ?? false;

  const perbaruiNomor = (kotak) => {
    const tautan = nomor.get(kotak.dataset.soal);
    // Latihan baru dihitung terjawab setelah diperiksa.
    const dijawab = terisi(kotak);
    tautan.classList.toggle('is-dijawab', dijawab);
    tautan.classList.toggle('is-ragu', ragu(kotak));
    tautan.setAttribute('aria-label', [
      `Soal ${tautan.textContent}`, dijawab ? 'dijawab' : 'belum dijawab', ragu(kotak) ? 'ragu-ragu' : '',
    ].filter(Boolean).join(', '));
  };

  const tutupPanel = () => {
    panel.classList.remove('is-terbuka');
    bukaPanel.setAttribute('aria-expanded', 'false');
  };

  const tampilkan = (urutan, fokus = true) => {
    aktif = Math.max(0, Math.min(soal.length - 1, urutan));
    soal.forEach((kotak, i) => { kotak.hidden = i !== aktif; });
    nomor.forEach((tautan, id) => {
      id === soal[aktif].dataset.soal ? tautan.setAttribute('aria-current', 'true') : tautan.removeAttribute('aria-current');
    });
    mundur.disabled = aktif === 0;
    maju.disabled = aktif === soal.length - 1;
    const lanjutan = cari('[data-lanjutan]');
    if (lanjutan) lanjutan.hidden = aktif !== soal.length - 1;
    if (!latihan) cari('[data-subtes]').textContent = soal[aktif].dataset.subtesSoal;
    tutupPanel();

    if (fokus) {
      scrollTo({ top: 0 });
      soal[aktif].focus({ preventScroll: true });
    }
  };

  mundur.addEventListener('click', () => tampilkan(aktif - 1));
  maju.addEventListener('click', () => tampilkan(aktif + 1));
  nomor.forEach((tautan, id) => tautan.addEventListener('click', (e) => {
    e.preventDefault();
    tampilkan(soal.findIndex((kotak) => kotak.dataset.soal === id));
  }));
  bukaPanel.addEventListener('click', () => {
    bukaPanel.setAttribute('aria-expanded', String(panel.classList.toggle('is-terbuka')));
  });

  const kumpulkan = latihan
    ? pasangLatihan({ soal, kirim, umumkan, perbaruiNomor })
    : pasangSimulasi({ sesi, sisa, soal, kirim, umumkan, perbaruiNomor, terpilih, tertulis, ragu });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const { dijawab, ditandai } = {
      dijawab: soal.filter(terisi).length,
      ditandai: soal.filter(ragu).length,
    };
    const kosong = soal.length - dijawab;
    cari('[data-ringkas]').textContent = [
      kosong > 0 ? `Masih ada ${kosong} soal yang belum dijawab.` : 'Semua soal sudah dijawab.',
      ditandai > 0 ? `${ditandai} soal ditandai ragu-ragu.` : '',
      latihan ? '' : 'Setelah dikumpulkan, jawaban tidak bisa diubah.',
    ].filter(Boolean).join(' ');
    dialog.showModal();
  });
  cari('[data-batal]').addEventListener('click', () => dialog.close());
  cari('[data-yakin]').addEventListener('click', (e) => {
    e.target.disabled = true;
    kumpulkan();
    e.target.disabled = false;
  });

  // Kembali lewat tombol Back tidak boleh menampilkan lembar yang sudah dikumpulkan.
  addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

  soal.forEach(perbaruiNomor);
  const belum = soal.findIndex((k) => !terisi(k));
  form.classList.add('is-siap');
  tampilkan(belum === -1 ? 0 : belum, false);
};

/** Menyimpan setiap perubahan ke server. Selama internet putus, jawaban dititipkan di perangkat ini. */
const pasangSimulasi = ({ sesi, sisa, soal, kirim, umumkan, perbaruiNomor, terpilih, tertulis, ragu }) => {
  const kunci = `rl-ujian-${sesi}`;
  const waktu = form.querySelector('[data-waktu]');
  let antrean = {};
  let batas = Date.now() + sisa * 1000;
  let jeda;
  let sedangKirim = false;
  let selesai = false;
  let diperingatkan = sisa <= 60 ? 2 : sisa <= 600 ? 1 : 0;

  const titip = () => {
    try {
      Object.keys(antrean).length > 0
        ? localStorage.setItem(kunci, JSON.stringify(antrean))
        : localStorage.removeItem(kunci);
    } catch {
      // Penyimpanan perangkat bisa dimatikan pengguna. Jawaban tetap dikirim ke server.
    }
  };

  const kumpulkan = () => {
    if (!navigator.onLine) {
      umumkan('Internet terputus. Jawabanmu dikumpulkan otomatis begitu tersambung lagi. Jangan tutup halaman ini.');
      addEventListener('online', kumpulkan, { once: true });
      return;
    }
    selesai = true;
    clearTimeout(jeda);
    try { localStorage.removeItem(kunci); } catch { /* sama seperti di atas */ }
    // submit() tidak memicu konfirmasi, dan formulir ikut membawa semua jawaban.
    form.submit();
  };

  const simpan = async () => {
    clearTimeout(jeda);
    const kiriman = { ...antrean };
    const isi = Object.entries(kiriman).map(([id, nilai]) => ({ soal: Number(id), ...nilai }));

    if (sedangKirim || selesai || isi.length === 0) return;
    sedangKirim = true;

    try {
      const { sisa: terbaru } = await kirim('jawaban', { jawaban: isi });
      batas = Date.now() + terbaru * 1000;
      // Jawaban yang diubah lagi selama pengiriman tetap berada di antrean.
      for (const [id, nilai] of Object.entries(kiriman)) if (antrean[id] === nilai) delete antrean[id];
      titip();
      umumkan('');
      if (Object.keys(antrean).length > 0) jeda = setTimeout(simpan, 300);
    } catch (galat) {
      if (galat.status === 409) {
        kumpulkan();
      } else if (galat.status === 401 || galat.status === 403) {
        umumkan('Kamu sudah keluar dari akun. Masuk lagi di tab lain, lalu muat ulang halaman ini. Jawabanmu aman di perangkat ini.');
      } else {
        umumkan('Belum tersimpan ke server. Jawabanmu aman di perangkat ini dan akan dikirim ulang.');
        jeda = setTimeout(simpan, 5000);
      }
    } finally {
      sedangKirim = false;
    }
  };

  const catat = (kotak) => {
    antrean[kotak.dataset.soal] = { opsi: Number(terpilih(kotak)?.value ?? 0) || null, ragu: ragu(kotak), isian: tertulis(kotak) };
    titip();
    perbaruiNomor(kotak);
    clearTimeout(jeda);
    jeda = setTimeout(simpan, 500);
  };

  try {
    antrean = JSON.parse(localStorage.getItem(kunci) ?? '{}');
  } catch {
    antrean = {};
  }

  for (const kotak of soal) {
    const titipan = antrean[kotak.dataset.soal];

    if (titipan) {
      const pilihan = kotak.querySelector(`input[type="radio"][value="${Number(titipan.opsi)}"]`);
      const isian = kotak.querySelector('.rl-ujian-isian input');
      if (pilihan) pilihan.checked = true;
      if (isian) isian.value = titipan.isian ?? '';
      kotak.querySelector('.rl-ujian-ragu input').checked = titipan.ragu;
    }
    // Isian dicatat sejak diketik, supaya tidak hilang bila halaman tertutup sebelum pindah kolom.
    kotak.addEventListener('input', () => catat(kotak));
  }

  const detak = () => {
    if (selesai) return;
    const detik = Math.max(0, Math.round((batas - Date.now()) / 1000));
    const [jam, menit] = [Math.floor(detik / 3600), Math.floor(detik / 60) % 60];
    waktu.textContent = [...(jam > 0 ? [jam] : []), menit, detik % 60].map((n) => String(n).padStart(2, '0')).join('.');
    waktu.classList.toggle('is-tipis', detik <= 300);

    if (detik <= 600 && diperingatkan === 0) {
      diperingatkan = 1;
      umumkan('Sisa waktu 10 menit.');
    } else if (detik <= 60 && diperingatkan === 1) {
      diperingatkan = 2;
      umumkan('Sisa waktu 1 menit. Jawaban dikumpulkan otomatis saat waktu habis.');
    }

    if (detik === 0) {
      clearInterval(jadwal);
      umumkan('Waktu habis. Jawabanmu sedang dikumpulkan.');
      kumpulkan();
    }
  };
  const jadwal = setInterval(detak, 1000);

  addEventListener('online', simpan);
  document.addEventListener('visibilitychange', () => { document.hidden ? simpan() : detak(); });
  simpan();

  return kumpulkan;
};

/** Latihan: jawaban dikunci satu per satu dan pembahasannya langsung ditampilkan. */
const pasangLatihan = ({ soal, kirim, umumkan, perbaruiNomor }) => {
  const elemen = (nama, teks = '', kelas = '') => Object.assign(document.createElement(nama), { textContent: teks, className: kelas });

  const bukaPembahasan = (kotak, hasil) => {
    const wadahBahas = kotak.querySelector('[data-bahas]');
    const judul = hasil.berbobot
      ? `Skormu ${hasil.skor[hasil.dijawab]} dari ${hasil.terbaik}`
      : hasil.benar ? 'Benar' : 'Belum tepat';
    const uraian = elemen('div');
    // Sudah disaring server lewat QuestionHtml, hanya berisi format teks sederhana.
    uraian.innerHTML = hasil.pembahasan;
    const judulBahas = elemen('h3', judul);
    wadahBahas.replaceChildren(judulBahas, uraian);

    if (hasil.sumber) {
      const sumber = elemen('p', 'Sumber: ', 'rl-bahas-sumber');
      const tautan = hasil.tautan ? Object.assign(elemen('a', hasil.sumber), { href: hasil.tautan, target: '_blank', rel: 'noopener' }) : hasil.sumber;
      sumber.append(tautan);
      wadahBahas.append(sumber);
    }

    const isian = kotak.querySelector('.rl-ujian-isian input');
    if (isian) {
      isian.value = hasil.isian;
      isian.disabled = true;
      judulBahas.after(elemen('p', `Kunci: ${hasil.kunci}`, 'rl-bahas-kunci'));
    }

    for (const label of kotak.querySelectorAll('[data-opsi]')) {
      const skor = hasil.skor[label.dataset.opsi];
      const input = label.querySelector('input');
      input.checked = Number(label.dataset.opsi) === hasil.dijawab;
      input.disabled = true;
      label.classList.toggle('is-kunci', skor === hasil.terbaik);
      label.classList.toggle('is-salah', input.checked && !hasil.benar && !hasil.berbobot);
      const catatan = [hasil.berbobot ? `Skor ${skor}` : '', !hasil.berbobot && skor === hasil.terbaik ? 'Kunci' : ''].filter(Boolean)[0];
      if (catatan) label.append(elemen('small', catatan));
    }

    wadahBahas.classList.add(hasil.benar ? 'is-benar' : 'is-belum');
    kotak.querySelector('[data-periksa]').hidden = true;
    kotak.dataset.terkunci = '';
    perbaruiNomor(kotak);
  };

  for (const kotak of soal) {
    const tombol = kotak.querySelector('[data-periksa]');
    const tersimpan = kotak.querySelector('[data-hasil]');

    if (tersimpan) bukaPembahasan(kotak, JSON.parse(tersimpan.dataset.hasil));

    const isian = kotak.querySelector('.rl-ujian-isian input');
    kotak.addEventListener('input', () => { tombol.disabled = isian?.value.trim() === ''; });
    // Enter memeriksa jawaban, bukan mengumpulkan seluruh latihan.
    isian?.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      tombol.click();
    });
    tombol.addEventListener('click', async () => {
      tombol.disabled = true;

      try {
        const hasil = await kirim('periksa', {
          soal: Number(kotak.dataset.soal),
          opsi: Number(kotak.querySelector('input:checked')?.value ?? 0),
          isian: isian?.value ?? '',
        });
        umumkan(hasil.kuota === 0 ? 'Kuota latihan gratis hari ini sudah habis. Kamu masih bisa membaca pembahasan soal yang sudah dijawab.' : '');
        bukaPembahasan(kotak, hasil);
      } catch (galat) {
        umumkan(galat.message || 'Belum bisa memeriksa jawaban. Pastikan internet tersambung, lalu coba lagi.');
        tombol.disabled = false;
      }
    });
  }

  return () => form.submit();
};

if (form && wadah) mulai(JSON.parse(wadah.textContent));
