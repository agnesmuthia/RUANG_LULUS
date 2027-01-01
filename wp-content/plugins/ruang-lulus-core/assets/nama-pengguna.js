/** Memberi tahu saat mengetik apakah nama pengguna masih bisa dipakai. Server tetap memeriksa ulang saat formulir dikirim. */
const form = document.querySelector('form[data-cek-nama]');
const isian = form?.querySelector('input[name="username"]');

if (isian) {
  const status = document.createElement('small');
  status.id = 'rl-username-status';
  status.setAttribute('aria-live', 'polite');
  status.style.fontWeight = '600';
  isian.closest('.rl-isian').append(status);
  isian.setAttribute('aria-describedby', `${isian.getAttribute('aria-describedby') ?? ''} ${status.id}`.trim());

  let jeda;
  let permintaan;

  const tampilkan = (pesan, boleh) => {
    status.textContent = pesan;
    status.style.color = boleh ? '#0f6b4a' : '#b3261e';
    isian.setAttribute('aria-invalid', String(!boleh));
  };

  const periksa = async (nama) => {
    permintaan = new AbortController();
    const alamat = new URL(form.dataset.cekNama);
    alamat.searchParams.set('nama', nama);

    try {
      const jawaban = await fetch(alamat, { signal: permintaan.signal });
      if (!jawaban.ok) return;
      const { boleh, pesan } = await jawaban.json();
      tampilkan(boleh ? `✓ ${pesan}` : `✗ ${pesan}`, boleh);
    } catch {
      // Gagal tersambung atau sudah diganti ketikan baru: biarkan kosong, server memeriksa saat dikirim.
    }
  };

  const jadwalkan = () => {
    clearTimeout(jeda);
    permintaan?.abort();
    status.textContent = '';
    isian.removeAttribute('aria-invalid');
    // Pesan dari kiriman sebelumnya sudah tidak berlaku untuk ketikan yang baru.
    isian.closest('.rl-isian').querySelector('.rl-salah')?.remove();

    const nama = isian.value.trim();
    if (nama.length >= 3) jeda = setTimeout(periksa, 400, nama);
  };

  isian.addEventListener('input', jadwalkan);
}
