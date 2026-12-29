// Memberi tahu server bahwa halaman ini dibuka dari tautan iklan. Yang dikirim hanya kode iklannya.
const kode = new URLSearchParams(location.search).get('utm_campaign');

if (kode) {
  const { alamat } = JSON.parse(document.getElementById('wp-script-module-data-rl-kunjungan').textContent);

  fetch(alamat, {
    method: 'POST',
    keepalive: true,
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ kode: kode.slice(0, 40) }),
  }).catch(() => {});
}
