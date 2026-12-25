// Membandingkan nilai tryout dengan passing grade SKD. Semua batasnya dibaca dari formulir, yang mengambilnya dari data/skd-cpns.php.
const baris = (teks, lolos) => {
  const p = document.createElement('p');
  p.className = lolos ? 'is-lolos' : 'is-kurang';
  p.textContent = teks;
  return p;
};
const bandingkan = (nama, nilai, batas) => nilai >= batas
  ? baris(`${nama} ${nilai}, melewati batas ${batas}`, true)
  : baris(`${nama} ${nilai}, kurang ${batas - nilai} dari batas ${batas}`, false);

for (const formulir of document.querySelectorAll('[data-rl-kalkulator]')) {
  const hasil = formulir.querySelector('[data-hasil]');
  const isian = [...formulir.querySelectorAll('input')];

  formulir.addEventListener('submit', (event) => {
    event.preventDefault();
    const salah = isian.find((input) => input.value === '' || !input.checkValidity());

    for (const input of isian) input.setAttribute('aria-invalid', String(input === salah));
    hasil.hidden = false;

    if (salah) {
      const kelipatan = salah.validity.stepMismatch ? (salah.step === '5' ? ', kelipatan 5' : ', tanpa koma') : '';
      hasil.replaceChildren(baris(`Isi nilai ${salah.dataset.nama} dengan angka 0 sampai ${salah.max}${kelipatan}.`, false));
      salah.focus();
      return;
    }

    const nilai = Object.fromEntries(isian.map((input) => [input.name, input.valueAsNumber]));
    const total = Object.values(nilai).reduce((a, b) => a + b, 0);
    const { total: batasTotal, tiu: batasTiu } = formulir.formasi.selectedOptions[0].dataset;
    const rincian = batasTotal
      ? [bandingkan('Total', total, Number(batasTotal)), bandingkan('TIU', nilai.tiu, Number(batasTiu))]
      : isian.map((input) => bandingkan(input.dataset.nama, input.valueAsNumber, Number(input.dataset.ambang)));
    const lolos = rincian.every((p) => p.className === 'is-lolos');
    const judul = document.createElement('strong');
    judul.textContent = lolos ? `Total ${total}, melewati passing grade` : `Total ${total}, belum melewati passing grade`;
    hasil.replaceChildren(judul, ...rincian);
  });
}
