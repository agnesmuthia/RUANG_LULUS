// Simulasi singkat di halaman ujian: satu rangkaian soal, satu batas waktu, sekali kumpul.
// Jawaban dinilai server dan tidak disimpan. Selama mengerjakan, titipannya hanya ada di tab ini.

import { elemen, tampilkanPembahasan } from 'rl-pembahasan';

const coba = document.querySelector('[data-rl-coba]');

const mulai = () => {
  const cari = (pilih) => coba.querySelector(pilih);
  const soal = [...coba.querySelectorAll('[data-soal]')];
  const nomor = new Map([...coba.querySelectorAll('[data-ke]')].map((n) => [n.dataset.ke, n]));
  const [maju, mundur, kumpul, kabar, hasil, waktu, bar] = ['maju', 'mundur', 'kumpulkan', 'kabar', 'hasil-coba', 'waktu', 'bar'].map((nama) => cari(`[data-${nama}]`));
  const dialog = cari('dialog');
  const kunci = `rl-coba-${coba.dataset.rlCoba}`;
  let aktif = 0;
  let batas = null;
  let jadwal;
  let selesai = false;

  const pilihan = (kotak) => Number(kotak.querySelector('input[type="radio"]:checked')?.value ?? 0);
  const isian = (kotak) => kotak.querySelector('.rl-ujian-isian input')?.value ?? '';
  const terisi = (kotak) => pilihan(kotak) > 0 || isian(kotak).trim() !== '';
  const jawaban = () => soal.filter(terisi).map((kotak) => ({ soal: Number(kotak.dataset.soal), opsi: pilihan(kotak), isian: isian(kotak).trim() }));
  const gulir = (tujuan) => tujuan.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });

  const titip = (isi) => {
    try {
      isi === null ? sessionStorage.removeItem(kunci) : sessionStorage.setItem(kunci, JSON.stringify(isi));
    } catch {
      // Penyimpanan browser bisa dimatikan. Simulasi tetap berjalan, hanya tidak bertahan saat halaman dimuat ulang.
    }
  };

  const perbarui = () => {
    for (const kotak of soal) {
      const n = nomor.get(kotak.dataset.soal);
      n.classList.toggle('is-dijawab', terisi(kotak));
      n.setAttribute('aria-label', `Soal ${n.textContent}, ${terisi(kotak) ? 'dijawab' : 'belum dijawab'}`);
    }
    cari('[data-terjawab]').textContent = `${soal.filter(terisi).length} dari ${soal.length}`;
  };

  const tampilkan = (urutan) => {
    aktif = urutan;
    soal.forEach((kotak, i) => { kotak.hidden = i !== aktif; });
    nomor.forEach((n, id) => { id === soal[aktif].dataset.soal ? n.setAttribute('aria-current', 'true') : n.removeAttribute('aria-current'); });
    mundur.disabled = aktif === 0;
    const terakhir = aktif === soal.length - 1;
    maju.disabled = terakhir && selesai;
    maju.textContent = terakhir && !selesai ? 'Kumpulkan' : 'Berikutnya';
    soal[aktif].focus({ preventScroll: true });
    // Setelah soal yang panjang, awal soal berikutnya bisa berada di atas layar.
    if (soal[aktif].getBoundingClientRect().top < bar.getBoundingClientRect().bottom) gulir(soal[aktif]);
  };

  const tulisHasil = ({ nilai, soal: rincian }) => {
    const jumlahkan = (nama) => nilai.reduce((n, bagian) => n + bagian[nama], 0);
    cari('[data-total]').textContent = jumlahkan('poin');
    cari('[data-maksimal]').textContent = `dari ${jumlahkan('maksimal')} poin`;
    cari('[data-nilai]').replaceChildren(...nilai.map(({ nama, jumlah, dijawab, benar, poin, maksimal, berbobot }) => {
      const kotak = elemen('div');
      const angka = elemen('dd', `${poin} dari ${maksimal}`);
      const kosong = `${jumlah - dijawab} kosong`;
      angka.append(elemen('small', berbobot ? `${dijawab} dijawab, ${kosong}` : `${benar} benar, ${dijawab - benar} salah, ${kosong}`));
      kotak.append(elemen('dt', nama), angka);
      return kotak;
    }));

    for (const kotak of soal) {
      const satu = rincian[kotak.dataset.soal];
      const n = nomor.get(kotak.dataset.soal);
      const dijawab = terisi(kotak);
      tampilkanPembahasan(kotak, satu);
      const status = !dijawab ? 'tidak dijawab' : satu.berbobot ? `skor ${satu.skor[satu.dijawab]}` : satu.benar ? 'benar' : 'salah';
      if (dijawab && !satu.berbobot) n.classList.add(satu.benar ? 'is-benar' : 'is-salah');
      n.setAttribute('aria-label', `Soal ${n.textContent}, ${status}`);
    }
  };

  const kumpulkan = async () => {
    if (selesai) return;
    selesai = true;
    clearInterval(jadwal);
    coba.querySelectorAll('.rl-coba-isi input').forEach((input) => { input.disabled = true; });
    kumpul.disabled = maju.disabled = true;
    kabar.textContent = 'Jawabanmu sedang dinilai.';

    try {
      const balasan = await fetch(coba.dataset.rlCoba, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', ...(coba.dataset.nonce && { 'X-WP-Nonce': coba.dataset.nonce }) },
        body: JSON.stringify({ jawaban: jawaban() }),
      });
      const data = await balasan.json();
      if (!balasan.ok) throw new Error(balasan.status === 403 ? 'Muat ulang halaman ini, lalu coba lagi.' : data.message, { cause: 'server' });

      titip(null);
      tulisHasil(data);
      kabar.textContent = '';
      kumpul.hidden = bar.hidden = true;
      hasil.hidden = false;
      tampilkan(0);
      hasil.focus({ preventScroll: true });
      gulir(hasil);
    } catch (galat) {
      // Jawaban tetap terkunci, supaya waktu yang habis tidak bisa ditambah. Yang diulang hanya pengirimannya.
      selesai = false;
      kumpul.disabled = false;
      kabar.textContent = galat.cause === 'server' ? galat.message : 'Belum bisa menilai. Pastikan internet tersambung, lalu tekan Kumpulkan lagi.';
    }
  };

  const detak = () => {
    const detik = Math.max(0, Math.round((batas - Date.now()) / 1000));
    waktu.textContent = [Math.floor(detik / 60), detik % 60].map((n) => String(n).padStart(2, '0')).join('.');
    waktu.classList.toggle('is-tipis', detik <= 300);
    if (detik === 0) {
      dialog.close();
      kumpulkan();
    }
  };

  const jalankan = (sampai) => {
    batas = sampai;
    cari('[data-petunjuk]').textContent = 'Sisa waktu';
    bar.classList.add('is-jalan');
    jadwal = setInterval(detak, 1000);
    detak();
  };

  const tanya = () => {
    const kosong = soal.length - soal.filter(terisi).length;
    if (kosong === soal.length) {
      kabar.textContent = 'Jawab dulu soalnya, baru kumpulkan.';
      return;
    }
    // Sesudah gagal terkirim, jawaban sudah terkunci dan tidak perlu ditanya lagi.
    if (soal[0].querySelector('input').disabled) {
      kumpulkan();
      return;
    }
    cari('[data-ringkas]').textContent = `${kosong > 0 ? `Masih ada ${kosong} soal yang belum dijawab.` : 'Semua soal sudah dijawab.'} Setelah dikumpulkan, jawaban tidak bisa diubah.`;
    dialog.showModal();
  };

  coba.addEventListener('input', () => {
    if (batas === null) jalankan(Date.now() + Number(coba.dataset.menit) * 60_000);
    kabar.textContent = '';
    titip({ batas, jawaban: jawaban() });
    perbarui();
  });
  mundur.addEventListener('click', () => tampilkan(aktif - 1));
  maju.addEventListener('click', () => { aktif === soal.length - 1 ? tanya() : tampilkan(aktif + 1); });
  nomor.forEach((n, id) => n.addEventListener('click', () => tampilkan(soal.findIndex((k) => k.dataset.soal === id))));
  kumpul.addEventListener('click', tanya);
  cari('[data-batal]').addEventListener('click', () => dialog.close());
  cari('[data-yakin]').addEventListener('click', () => { dialog.close(); kumpulkan(); });
  cari('[data-lihat]').addEventListener('click', () => { tampilkan(0); gulir(soal[0]); });
  cari('[data-ulang]').addEventListener('click', () => location.reload());

  // Memuat ulang halaman tidak menambah waktu dan tidak menghapus jawaban.
  try {
    const titipan = JSON.parse(sessionStorage.getItem(kunci));
    for (const { soal: id, opsi, isian: teks } of titipan?.jawaban ?? []) {
      const kotak = soal.find((k) => k.dataset.soal === String(id));
      const radio = kotak?.querySelector(`input[value="${Number(opsi)}"]`);
      if (radio) radio.checked = true;
      if (kotak && teks) kotak.querySelector('.rl-ujian-isian input').value = teks;
    }
    if (titipan) jalankan(titipan.batas);
  } catch {
    titip(null);
  }

  nomor.get(soal[0].dataset.soal).setAttribute('aria-current', 'true');
  perbarui();
};

if (coba) mulai();
