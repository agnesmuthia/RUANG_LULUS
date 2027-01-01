// Daftar periksa SEO dan saran tautan, dihitung di peramban dari yang sedang diketik.
(() => {
  const el = (id) => document.getElementById(id);
  const halaman = JSON.parse(el('rl-halaman').textContent);
  const isi = () => (window.tinymce?.get('rl-content') && !window.tinymce.get('rl-content').isHidden() ? window.tinymce.get('rl-content').getContent() : el('rl-content').value);
  const tambah = (html) => {
    const editor = window.tinymce?.get('rl-content');
    if (editor && !editor.isHidden()) {
      editor.setContent(editor.getContent() + html);
    } else {
      el('rl-content').value += `\n${html}`;
    }
    periksa();
  };
  const aman = (teks) => teks.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
  const kecil = (teks) => teks.toLocaleLowerCase('id').replace(/\s+/g, ' ').trim();
  const singkatan = /\b(cpns|pppk|twk|tiu|tkp|tka|skd|skb|cat|utbk|snbt|lpdp|ielts|osn|tni|sd|smp|sma|smk)\b/gi;
  const besar = (teks) => teks.replace(/(^|\s)\p{Ll}/gu, (c) => c.toLocaleUpperCase('id')).replace(singkatan, (s) => s.toUpperCase());

  el('rl-kerangka').addEventListener('click', () => {
    const kata = aman(el('rl-keyword').value.trim() || 'topik ini');
    tambah(
      `<p>Tulis dua kalimat pembuka yang menyebut ${kata} dan apa yang akan didapat pembaca.</p>` +
      `<h2>Apa itu ${kata}</h2><p></p>` +
      `<h2>Contoh dan cara menjawab: ${kata}</h2><p></p>` +
      `<h2>Kesalahan yang sering terjadi</h2><ul><li></li></ul>` +
      `<h2>Langkah belajar berikutnya</h2><p></p>`,
    );
  });

  let judulTerakhir = null;
  const saranJudul = (kata) => {
    if (kata === judulTerakhir) return;
    judulTerakhir = kata;
    const K = besar(kata);
    el('rl-saran-judul').replaceChildren(
      ...(kata ? [`${K} dan Pembahasannya`, `${K}: Panduan untuk Pemula`, `Cara Belajar ${K} dengan Terarah`] : []).map((judul) => {
        const tombol = Object.assign(document.createElement('button'), { type: 'button', className: 'button-link', textContent: judul });
        tombol.addEventListener('click', () => { el('rl-title').value = judul; periksa(); });
        return tombol;
      }),
    );
  };

  let terkaitTerakhir = null;
  const terkait = (cari) => {
    if (cari === terkaitTerakhir) return;
    terkaitTerakhir = cari;
    const kata = new Set(cari.split(/[^\p{L}\p{N}]+/u).filter((k) => k.length > 2 && !['dan', 'yang', 'untuk', 'cara', 'dengan'].includes(k)));
    const urut = halaman
      .map((h) => ({ ...h, nilai: kecil(h.judul).split(/[^\p{L}\p{N}]+/u).filter((k) => kata.has(k)).length }))
      .filter((h) => h.nilai > 0)
      .sort((a, b) => b.nilai - a.nilai)
      .slice(0, 6);
    el('rl-terkait').replaceChildren(
      ...(urut.length ? urut : [null]).map((h) => {
        const li = document.createElement('li');
        if (!h) {
          li.textContent = 'Belum ada halaman yang judulnya cocok.';
          return li;
        }
        const tombol = Object.assign(document.createElement('button'), { type: 'button', className: 'button button-small', textContent: 'Sisipkan' });
        tombol.addEventListener('click', () => tambah(`<p>Baca juga: <a href="${aman(h.url)}">${aman(h.judul)}</a></p>`));
        li.append(h.judul, ' ', tombol);
        return li;
      }),
    );
  };

  function periksa() {
    const kata = kecil(el('rl-keyword').value);
    const judul = el('rl-title').value.trim();
    const ringkasan = el('rl-summary').value.trim();
    const dok = new DOMParser().parseFromString(isi(), 'text/html');
    const teks = kecil(dok.body.textContent ?? '');
    const jumlah = teks ? teks.split(' ').length : 0;
    const subjudul = [...dok.querySelectorAll('h2, h3')];
    const ada = (t) => kata !== '' && kecil(t).includes(kata);
    const hasil = [
      [ada(judul), 'Kata kunci ada di judul'],
      [judul.length > 0 && judul.length <= 60, `Judul paling panjang 60 huruf (sekarang ${judul.length})`],
      [ringkasan.length >= 70 && ringkasan.length <= 160, `Deskripsi 70 sampai 160 huruf (sekarang ${ringkasan.length})`],
      [ada(ringkasan), 'Kata kunci ada di deskripsi'],
      [ada(teks.split(' ').slice(0, 100).join(' ')), 'Kata kunci muncul di 100 kata pertama'],
      [subjudul.length >= 2, 'Minimal dua subjudul (Heading 2)'],
      [subjudul.some((h) => ada(h.textContent)), 'Kata kunci ada di salah satu subjudul'],
      [jumlah >= 300, `Minimal 300 kata (sekarang ${jumlah})`],
      [[...dok.querySelectorAll('a[href]')].some((a) => a.href.startsWith(location.origin)), 'Ada tautan ke halaman lain di situsmu'],
      [[...dok.querySelectorAll('img')].every((img) => img.alt.trim() !== ''), 'Semua gambar punya teks pengganti'],
    ];
    el('rl-nilai').textContent = `${hasil.filter(([ok]) => ok).length} dari ${hasil.length} terpenuhi`;
    el('rl-periksa').replaceChildren(
      ...hasil.map(([ok, label]) => {
        const li = document.createElement('li');
        li.className = ok ? 'is-done' : '';
        const ikon = Object.assign(document.createElement('span'), { className: `dashicons ${ok ? 'dashicons-yes-alt' : 'dashicons-marker'}` });
        ikon.setAttribute('aria-hidden', 'true');
        const keterangan = Object.assign(document.createElement('span'), { className: 'screen-reader-text', textContent: ok ? 'Sudah: ' : 'Belum: ' });
        li.append(ikon, keterangan, label);
        return li;
      }),
    );
    saranJudul(el('rl-keyword').value.trim());
    terkait(`${kata} ${kecil(judul)}`);
  }

  ['rl-keyword', 'rl-title', 'rl-summary', 'rl-content'].forEach((id) => el(id).addEventListener('input', periksa));
  // Editor visual dipasang belakangan, jadi isinya diperiksa berkala.
  setInterval(periksa, 1500);
  periksa();
})();
