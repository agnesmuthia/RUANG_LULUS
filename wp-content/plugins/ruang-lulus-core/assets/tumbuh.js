// Tombol salin dan centang kalender di halaman Tumbuhkan pengunjung.
(() => {
  const salin = async (teks, tombol) => {
    try {
      await navigator.clipboard.writeText(teks);
    } catch {
      // Situs tanpa HTTPS tidak mengizinkan papan klip modern.
      const kotak = Object.assign(document.createElement('textarea'), { value: teks });
      document.body.append(kotak);
      kotak.select();
      document.execCommand('copy');
      kotak.remove();
    }
    const asli = tombol.textContent;
    tombol.textContent = 'Tersalin';
    setTimeout(() => { tombol.textContent = asli; }, 1500);
  };

  document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-salin], [data-salin-nilai]');
    if (tombol) {
      salin(tombol.dataset.salinNilai ?? document.getElementById(tombol.dataset.salin).value, tombol);
    }

    // Teks yang sudah diedit ikut terbawa saat tombol Bagikan ditekan.
    const bagikan = event.target.closest('[data-bagikan]');
    if (bagikan) {
      const url = new URL(bagikan.href);
      if (url.searchParams.has('text')) {
        url.searchParams.set('text', document.getElementById(bagikan.dataset.bagikan).value);
        bagikan.href = url.toString();
      }
    }
  });

  document.addEventListener('change', async (event) => {
    const centang = event.target.closest('input[data-hari]');
    if (!centang) return;
    const data = new URLSearchParams({ action: 'rl_plan_tick', _ajax_nonce: window.rlTumbuh.nonce, hari: centang.dataset.hari, selesai: centang.checked ? '1' : '0' });
    try {
      const jawaban = await (await fetch(window.ajaxurl, { method: 'POST', body: data })).json();
      if (!jawaban.success) throw new Error();
      document.getElementById('rl-maju').textContent = jawaban.data.jumlah;
      document.getElementById('rl-batang-maju').value = jawaban.data.jumlah;
    } catch {
      centang.checked = !centang.checked;
      window.alert('Centang belum tersimpan. Muat ulang halaman lalu coba lagi.');
    }
  });
})();
