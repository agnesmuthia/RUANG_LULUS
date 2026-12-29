// Rekaman yang dipakai beberapa soal cukup punya satu pemutar, jadi suaranya tidak terputus saat pindah soal.

const keterangan = (urutan) => {
  const [awal, akhir] = [urutan[0] + 1, urutan.at(-1) + 1];
  return akhir - awal === urutan.length - 1 ? `Rekaman untuk soal ${awal} sampai ${akhir}` : 'Rekaman untuk soal ini';
};

/**
 * Pemutar tidak boleh dipindah setelah ini, karena memindahkannya menghentikan suara.
 *
 * @param {HTMLElement[]} soal Semua kotak soal, berurutan dan berada di induk yang sama.
 * @returns {(kotak: HTMLElement) => void} Dipanggil setiap kali soal yang tampil berganti.
 */
export const pasangRekaman = (soal) => {
  const pemakai = new Map();

  soal.forEach((kotak, i) => {
    const suara = kotak.querySelector(':scope > .rl-rekaman audio');
    if (suara) pemakai.set(suara.src, [...(pemakai.get(suara.src) ?? []), i]);
  });

  const pemutar = [];

  for (const urutan of pemakai.values()) {
    const [utama, ...kembar] = urutan.map((i) => soal[i].querySelector(':scope > .rl-rekaman'));

    if (kembar.length > 0) {
      kembar.forEach((bingkai) => bingkai.remove());
      utama.querySelector('figcaption').textContent = keterangan(urutan);
      utama.classList.add('is-bersama');
      soal[0].before(utama);
    }

    pemutar.push({ bingkai: utama, untuk: new Set(urutan.map((i) => soal[i])) });
  }

  return (kotak) => {
    for (const { bingkai, untuk } of pemutar) {
      const dipakai = untuk.has(kotak);
      bingkai.hidden = !dipakai;
      if (!dipakai) bingkai.querySelector('audio').pause();
    }
  };
};
