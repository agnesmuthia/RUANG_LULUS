// Membaca dan mengisi jawaban satu soal, apa pun bentuknya. Dipakai lembar ujian (ujian.js) dan simulasi singkat (coba.js).
// Pilihan ganda kompleks dan benar/salah ditulis di "isian" sebagai "12:1,15:0": nomor pilihan, lalu tandanya.

const teks = (kotak) => kotak.querySelector('.rl-ujian-isian input');
const tanda = (kotak) => [...kotak.querySelectorAll('[data-tanda]')];

export const bacaJawaban = (kotak) => ({
  opsi: Number(kotak.querySelector('.rl-ujian-opsi input[type="radio"]:checked')?.value ?? 0),
  isian: teks(kotak)?.value.trim() ?? tanda(kotak).filter((input) => input.checked).map((input) => `${input.dataset.tanda}:${input.value}`).join(','),
});

export const isiJawaban = (kotak, { opsi, isian }) => {
  const pilihan = kotak.querySelector(`.rl-ujian-opsi input[type="radio"][value="${Number(opsi)}"]`);
  const ditandai = new Set((isian ?? '').split(','));
  if (pilihan) pilihan.checked = true;
  if (teks(kotak)) teks(kotak).value = isian ?? '';
  for (const input of tanda(kotak)) input.checked = ditandai.has(`${input.dataset.tanda}:${input.value}`);
};

export const terjawab = (kotak) => {
  const { opsi, isian } = bacaJawaban(kotak);
  return opsi > 0 || isian !== '';
};

/** Benar atau salah baru lengkap bila semua pernyataan sudah ditandai. */
export const lengkap = (kotak) => terjawab(kotak)
  && [...kotak.querySelectorAll('.rl-pernyataan [data-opsi]')].every((baris) => baris.querySelector(':checked'));
