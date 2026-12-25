// Membuka kunci dan pembahasan satu soal. Dipakai latihan (ujian.js) dan simulasi singkat (coba.js).

export const elemen = (nama, teks = '', kelas = '') => Object.assign(document.createElement(nama), { textContent: teks, className: kelas });

export const tampilkanPembahasan = (kotak, hasil) => {
  const wadahBahas = kotak.querySelector('[data-bahas]');
  const judul = hasil.dijawab === null && !hasil.isian ? 'Tidak dijawab' : hasil.berbobot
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

  const lapor = elemen('p', '', 'rl-bahas-lapor');
  lapor.append(Object.assign(elemen('a', 'Laporkan soal ini'), { href: hasil.lapor, target: '_blank', rel: 'noopener' }));
  wadahBahas.append(lapor);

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
};
