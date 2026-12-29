// Simulasi bisnis di wp-admin. Rumusnya di hitung(), sisanya hanya tampilan.
export function hitung({ anggaran, cpc, persen, harga, lain, potongan }) {
  const klik = cpc > 0 ? Math.floor(anggaran / cpc) : 0;
  // Pembulatan kecil mencegah 2,9999999 pembeli akibat perhitungan desimal.
  const pembeli = Math.floor(+(klik * persen / 100).toFixed(6));
  const modal = anggaran + lain;
  const bersihPerPaket = harga * (1 - potongan / 100);
  const labaDari = (jumlah) => Math.round(jumlah * bersihPerPaket - modal);
  const laba = labaDari(pembeli);

  return {
    klik,
    pembeli,
    modal,
    labaDari,
    laba,
    omzet: pembeli * harga,
    roi: modal > 0 ? laba / modal * 100 : null,
    biayaPembeli: pembeli > 0 ? anggaran / pembeli : null,
    impas: bersihPerPaket > 0 ? Math.ceil(+(modal / bersihPerPaket).toFixed(6)) : null,
  };
}

const angka = (nilai, desimal = 0) => nilai.toLocaleString('id-ID', { maximumFractionDigits: desimal });
const rupiah = (nilai) => `${nilai < 0 ? '−' : ''}Rp${angka(Math.abs(Math.round(nilai)))}`;
const singkat = (nilai) => {
  const besar = Math.abs(nilai);
  const tanda = nilai < 0 ? '−' : '';
  if (besar >= 1e6) return `${tanda}Rp${angka(besar / 1e6, 1)} jt`;
  return besar >= 1e3 ? `${tanda}Rp${angka(besar / 1e3)} rb` : `${tanda}Rp${angka(besar)}`;
};
const persenan = (nilai) => (nilai === null ? '–' : `${nilai < 0 ? '−' : ''}${angka(Math.abs(nilai))}%`);

function saran(isi, hasil) {
  if (hasil.klik === 0) return 'Isi anggaran dan biaya per klik supaya jumlah kliknya terhitung.';
  if (hasil.impas === null) return 'Isi harga paket supaya omzetnya terhitung.';

  const minimal = hasil.impas / hasil.klik * 100;

  if (hasil.laba > 0) return `Untung. Balik modal tercapai pada ${angka(hasil.impas)} pembeli, dan perkiraanmu ${angka(hasil.pembeli)}.`;
  if (hasil.laba === 0) return 'Pas balik modal, belum ada laba.';

  const cpcMaksimal = Math.floor(isi.anggaran / (hasil.impas / (isi.persen / 100)));
  const jalan = [
    minimal <= 100 ? `pembeli mencapai ${angka(Math.ceil(minimal * 10) / 10, 1)}% dari pengunjung` : '',
    isi.persen > 0 && cpcMaksimal > 0 ? `biaya per klik turun menjadi sekitar ${rupiah(cpcMaksimal)}` : '',
  ].filter(Boolean);

  return `Rugi. Supaya balik modal kamu perlu ${angka(hasil.impas)} pembeli${jalan.length ? `, misalnya bila ${jalan.join(' atau ')}` : ''}.`;
}

const SVG = 'http://www.w3.org/2000/svg';
const buat = (nama, atribut = {}, teks = '') => {
  const elemen = document.createElementNS(SVG, nama);
  for (const [kunci, nilai] of Object.entries(atribut)) elemen.setAttribute(kunci, nilai);
  elemen.textContent = teks;
  return elemen;
};
/** Jarak garis bantu yang bulat: 1, 2, 2,5, atau 5 dikali pangkat sepuluh. */
const langkahBulat = (rentang, jumlah) => {
  const kasar = rentang / jumlah;
  const pangkat = 10 ** Math.floor(Math.log10(kasar));
  return [1, 2, ...(pangkat > 1 ? [2.5] : []), 5, 10].map((kali) => kali * pangkat).find((langkah) => langkah >= kasar);
};

function gambar(wadah, hasil) {
  const lebar = Math.max(280, wadah.clientWidth);
  const tinggi = 280;
  const tepi = { kiri: 72, kanan: 16, atas: 24, bawah: 40 };
  const ujung = Math.max(10, Math.ceil(Math.max(hasil.pembeli, hasil.impas ?? 0) * 1.6));
  const bawah = Math.min(0, hasil.labaDari(0));
  const atas = Math.max(0, hasil.labaDari(ujung));
  const rentang = atas - bawah || 1;
  const x = (jumlah) => tepi.kiri + jumlah / ujung * (lebar - tepi.kiri - tepi.kanan);
  const y = (laba) => tepi.atas + (atas - laba) / rentang * (tinggi - tepi.atas - tepi.bawah);
  const svg = buat('svg', { viewBox: `0 0 ${lebar} ${tinggi}`, width: lebar, height: tinggi, tabindex: 0, role: 'img', 'aria-label': `Laba bersih ${rupiah(hasil.laba)} pada ${angka(hasil.pembeli)} pembeli. Tekan panah kiri atau kanan untuk membaca titik lain.` });

  const langkahY = langkahBulat(rentang, 4);
  for (let nilai = Math.ceil(bawah / langkahY) * langkahY; nilai <= atas; nilai += langkahY) {
    svg.append(
      buat('line', { x1: tepi.kiri, x2: lebar - tepi.kanan, y1: y(nilai), y2: y(nilai), class: nilai === 0 ? 'nol' : 'bantu' }),
      buat('text', { x: tepi.kiri - 8, y: y(nilai) + 4, 'text-anchor': 'end' }, singkat(nilai)),
    );
  }

  const langkahX = Math.max(1, langkahBulat(ujung, lebar < 420 ? 4 : 7));
  for (let jumlah = 0; jumlah <= ujung; jumlah += langkahX) {
    svg.append(buat('text', { x: x(jumlah), y: tinggi - 20, 'text-anchor': 'middle' }, angka(jumlah)));
  }
  svg.append(buat('text', { x: (tepi.kiri + lebar - tepi.kanan) / 2, y: tinggi - 4, 'text-anchor': 'middle' }, 'Jumlah pembeli'));

  if (hasil.impas !== null && hasil.modal > 0) {
    const diKanan = x(hasil.impas) > lebar / 2;
    svg.append(
      buat('line', { x1: x(hasil.impas), x2: x(hasil.impas), y1: tepi.atas, y2: tinggi - tepi.bawah, class: 'impas' }),
      buat('text', { x: x(hasil.impas) + (diKanan ? -6 : 6), y: tepi.atas - 8, 'text-anchor': diKanan ? 'end' : 'start' }, `Balik modal: ${angka(hasil.impas)} pembeli`),
    );
  }

  const bidik = buat('line', { y1: tepi.atas, y2: tinggi - tepi.bawah, class: 'bidik', visibility: 'hidden' });
  const titik = buat('circle', { r: 5, class: 'titik' });
  svg.append(bidik, buat('line', { x1: x(0), y1: y(hasil.labaDari(0)), x2: x(ujung), y2: y(hasil.labaDari(ujung)), class: 'garis' }), titik);

  const keterangan = document.createElement('p');
  keterangan.className = 'rl-keterangan';
  keterangan.hidden = true;
  const isi = [document.createElement('strong'), document.createElement('span')];
  keterangan.append(...isi);

  let dipilih = hasil.pembeli;
  const letakkan = (jumlah) => { titik.setAttribute('cx', x(jumlah)); titik.setAttribute('cy', y(hasil.labaDari(jumlah))); };
  const tunjuk = (jumlah) => {
    dipilih = Math.min(ujung, Math.max(0, jumlah));
    letakkan(dipilih);
    bidik.setAttribute('x1', x(dipilih));
    bidik.setAttribute('x2', x(dipilih));
    bidik.setAttribute('visibility', 'visible');
    isi[0].textContent = rupiah(hasil.labaDari(dipilih));
    isi[1].textContent = `${angka(dipilih)} pembeli${hasil.klik > 0 ? `, ${angka(dipilih / hasil.klik * 100, 1)}% dari klik` : ''}`;
    keterangan.hidden = false;
    keterangan.style.left = `${Math.min(lebar - keterangan.offsetWidth, Math.max(0, x(dipilih) - keterangan.offsetWidth / 2))}px`;
  };
  const lepas = () => { dipilih = hasil.pembeli; letakkan(dipilih); bidik.setAttribute('visibility', 'hidden'); keterangan.hidden = true; };

  letakkan(hasil.pembeli);
  svg.addEventListener('pointermove', (event) => tunjuk(Math.round((event.clientX - svg.getBoundingClientRect().left - tepi.kiri) / (lebar - tepi.kiri - tepi.kanan) * ujung)));
  svg.addEventListener('pointerleave', lepas);
  svg.addEventListener('focus', () => tunjuk(dipilih));
  svg.addEventListener('blur', lepas);
  svg.addEventListener('keydown', (event) => {
    const arah = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    if (!arah) return;
    event.preventDefault();
    tunjuk(dipilih + arah * Math.max(1, Math.round(ujung / 40)));
  });
  wadah.replaceChildren(svg, keterangan);
}

const halaman = globalThis.document?.querySelector('[data-rl-bisnis]');

if (halaman) {
  const formulir = halaman.querySelector('form');
  const angkaan = [...formulir.querySelectorAll('input[type=number]')];
  const geseran = new Map([...formulir.querySelectorAll('input[type=range]')].map((geser) => [geser.dataset.untuk, geser]));
  const grafik = halaman.querySelector('[data-grafik]');
  const tabel = halaman.querySelector('[data-tabel]');
  let hasil;

  const perbarui = () => {
    const isi = Object.fromEntries(angkaan.map((input) => [input.name, Math.min(Number(input.max), Math.max(0, input.valueAsNumber || 0))]));
    hasil = hitung(isi);
    const teks = {
      laba: rupiah(hasil.laba),
      saran: saran(isi, hasil),
      omzet: rupiah(hasil.omzet),
      roi: persenan(hasil.roi),
      klik: angka(hasil.klik),
      pembeli: angka(hasil.pembeli),
      biayaPembeli: hasil.biayaPembeli === null ? '–' : rupiah(hasil.biayaPembeli),
      impas: hasil.impas === null ? '–' : angka(hasil.impas),
    };

    for (const tempat of halaman.querySelectorAll('[data-hasil]')) tempat.textContent = teks[tempat.dataset.hasil];
    for (const [nama, geser] of geseran) geser.value = isi[nama];
    for (const tombol of formulir.querySelectorAll('[data-harga]')) tombol.setAttribute('aria-pressed', String(Number(tombol.dataset.harga) === isi.harga));

    tabel.replaceChildren(...[...new Set([0.5, 1, 2, 3, 5, 10, isi.persen])].sort((a, b) => a - b).map((persen) => {
      const baris = document.createElement('tr');
      const nilai = hitung({ ...isi, persen });
      if (persen === isi.persen) baris.className = 'is-dipilih';
      baris.append(...[`${angka(persen, 2)}%${persen === isi.persen ? ' (rencanamu)' : ''}`, angka(nilai.pembeli), rupiah(nilai.omzet), rupiah(nilai.laba), persenan(nilai.roi)].map((isiSel) => {
        const sel = document.createElement('td');
        sel.className = 'num';
        sel.textContent = isiSel;
        return sel;
      }));
      return baris;
    }));
    gambar(grafik, hasil);
  };
  const isikan = (nilai) => {
    for (const [nama, isi] of Object.entries(nilai)) formulir.elements[nama].value = isi;
    perbarui();
  };

  formulir.addEventListener('input', ({ target }) => (target.dataset.untuk ? isikan({ [target.dataset.untuk]: target.value }) : perbarui()));
  formulir.addEventListener('submit', (event) => event.preventDefault());
  formulir.addEventListener('reset', () => setTimeout(perbarui));
  formulir.addEventListener('click', ({ target }) => {
    if (target.dataset.harga) isikan({ harga: target.dataset.harga });
    if (target.dataset.nyata) isikan(JSON.parse(target.dataset.nyata));
  });
  new ResizeObserver(() => gambar(grafik, hasil)).observe(halaman);
  perbarui();
}
