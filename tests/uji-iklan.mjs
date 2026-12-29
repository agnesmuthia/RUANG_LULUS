/**
 * Beranda untuk pencarian, tautan iklan, dan simulasi bisnis di browser.
 * Membutuhkan minimal satu paket simulasi yang sudah terbit.
 *
 *   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-iklan.mjs
 */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { hitung } from '../wp-content/plugins/ruang-lulus-core/assets/bisnis.js';

const { ALAMAT = 'http://localhost:8099', ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const lulus = (label) => console.log(`  lulus  ${label}`);

const dasar = { anggaran: 500_000, cpc: 1_000, persen: 2, harga: 99_000, lain: 0, potongan: 0 };
let hasil = hitung(dasar);
assert.deepEqual([hasil.klik, hasil.pembeli, hasil.omzet, hasil.laba, hasil.roi, hasil.impas, hasil.biayaPembeli], [500, 10, 990_000, 490_000, 98, 6, 50_000]);
hasil = hitung({ ...dasar, harga: 35_000, lain: 50_000, potongan: 0.7 });
assert.deepEqual([hasil.omzet, hasil.laba, hasil.impas], [350_000, 350_000 - 2_450 - 550_000, 16]);
assert.equal(hitung({ ...dasar, persen: 0.6 }).pembeli, 3);
assert.deepEqual(Object.values(hitung({ anggaran: 0, cpc: 0, persen: 0, harga: 0, lain: 0, potongan: 0 })).map((nilai) => (typeof nilai === 'function' ? '' : nilai)), [0, 0, 0, '', 0, 0, null, null, null]);
lulus('rumus simulasi bisnis benar, termasuk saat semua isian nol');

const browser = await chromium.launch();
const galat = [];
const buka = async (lebar = 1280, pilihan = {}) => {
  const halaman = await (await browser.newContext({ viewport: { width: lebar, height: 900 }, deviceScaleFactor: 2, ...pilihan })).newPage();
  halaman.on('pageerror', (error) => galat.push(error.message));
  return halaman;
};
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/${nama}.png`, fullPage: true });
const muat = (halaman) => halaman.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
const wpAdmin = (page) => `${ALAMAT}/wp-admin/admin.php?page=${page}`;

for (const lebar of [1280, 390]) {
  const tamu = await buka(lebar);
  await tamu.goto(ALAMAT);
  assert.match(await tamu.title(), /^Latihan Soal .+ \| /);
  assert.equal(await tamu.locator('h1').count(), 1);
  const tautan = await tamu.locator('.rl-latihan a').evaluateAll((semua) => semua.map((a) => a.href));
  assert.ok(tautan.length > 0 && await muat(tamu));
  if (lebar === 1280) {
    for (const alamat of new Set(tautan)) {
      const jawaban = await tamu.request.get(alamat);
      assert.equal(jawaban.status(), 200, alamat);
      assert.doesNotMatch(await jawaban.text(), /<meta name=.robots. content=.[^>]*noindex/, alamat);
    }
  }
  assert.equal(await tamu.locator('#wp-script-module-data-rl-kunjungan').count(), 0, 'pencatat iklan aktif sebelum ada iklan; jalankan di situs tanpa iklan');
}
lulus('judul beranda memuat ujian, semua tautan latihan terbuka dan boleh masuk Google');
lulus('tanpa iklan, tidak ada pencatat kunjungan');

const admin = await buka();
await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', ADMIN);
await admin.fill('#user_pass', SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');

const nama = `Uji ${Date.now()}`;
const buatIklan = async (judul) => {
  await admin.goto(wpAdmin('rl-hasil-iklan'));
  await admin.fill('#rl-nama', judul);
  await admin.selectOption('#rl-tempat', 'meta');
  await admin.getByRole('button', { name: 'Buat tautan' }).click();
  return (await admin.locator('.notice-success li').innerText()).trim();
};
const tautan = await buatIklan(nama);
assert.match(tautan, /utm_source=meta&utm_medium=paid_social&utm_campaign=meta-uji-\d+$/);
await admin.selectOption('#rl-iklan-biaya', { label: nama });
await admin.fill('#rl-biaya', '50.000');
await admin.getByRole('button', { name: 'Simpan biaya' }).click();
await admin.locator('.notice-success', { hasText: 'Rp50.000' }).waitFor();
lulus('tautan iklan dibuat dan biayanya dicatat');

const pengunjung = await buka(390);
const tercatat = pengunjung.waitForResponse('**/kunjungan');
await pengunjung.goto(tautan);
assert.equal((await tercatat).status(), 204);
const cookie = (await pengunjung.context().cookies()).filter(({ name }) => name === 'rl_iklan');
assert.equal(cookie.length, 1);
assert.ok(cookie[0].httpOnly && tautan.endsWith(cookie[0].value));
const lagi = pengunjung.waitForResponse('**/kunjungan');
await pengunjung.goto(tautan);
await lagi;
await pengunjung.goto(ALAMAT);
const baris = admin.locator('.rl-hasil-iklan tr', { hasText: nama });
await admin.goto(wpAdmin('rl-hasil-iklan'));
assert.match(await baris.locator('td').nth(3).innerText(), /^1\b/);
assert.match(await baris.innerText(), /−Rp50\.000[\s\S]*Data masih sedikit/);
await potret(admin, 'hasil-iklan');
lulus('satu peramban dihitung satu pengunjung, hanya kode iklan yang disimpan');

await admin.goto(wpAdmin('rl-bisnis'));
const nilai = (kunci) => admin.locator(`[data-hasil="${kunci}"]`).innerText();
await admin.fill('#rl-anggaran', '500000');
await admin.fill('#rl-cpc', '1000');
await admin.fill('#rl-persen', '2');
await admin.fill('#rl-harga', '99000');
await admin.fill('#rl-potongan', '0');
assert.deepEqual([await nilai('laba'), await nilai('omzet'), await nilai('roi'), await nilai('klik'), await nilai('pembeli'), await nilai('impas')], ['Rp490.000', 'Rp990.000', '98%', '500', '10', '6']);
await admin.locator('[data-untuk="cpc"]').evaluate((geser) => { geser.value = 2000; geser.dispatchEvent(new Event('input', { bubbles: true })); });
assert.equal(await admin.inputValue('#rl-cpc'), '2000');
assert.equal(await nilai('laba'), '−Rp5.000');
assert.match(await nilai('saran'), /^Rugi\. Supaya balik modal kamu perlu 6 pembeli/);
await admin.locator('.rl-grafik svg').focus();
await admin.keyboard.press('ArrowRight');
assert.match(await admin.locator('.rl-keterangan').innerText(), /6 pembeli/);
await admin.getByRole('button', { name: /^Pakai hasil iklan/ }).click();
assert.equal(await admin.inputValue('#rl-anggaran'), '50000');
await admin.getByRole('button', { name: 'Kembalikan angka awal' }).click();
await admin.waitForFunction(() => document.querySelector('#rl-anggaran').value === '500000');
await potret(admin, 'simulasi-bisnis');
await admin.setViewportSize({ width: 390, height: 844 });
await admin.waitForTimeout(300);
assert.ok(await muat(admin));
await potret(admin, 'simulasi-bisnis-hp');
await admin.goto(wpAdmin('rl-hasil-iklan'));
assert.ok(await muat(admin));
lulus('simulasi langsung menghitung dari isian, geseran, dan data iklan, juga di layar HP');

await admin.setViewportSize({ width: 1280, height: 900 });
await admin.goto(wpAdmin('rl-seo'));
await admin.locator('#rl-kata-kunci', { hasText: 'kata kunci sudah punya halaman berisi' }).waitFor();
await admin.goto(wpAdmin('rl-hasil-iklan'));
await admin.getByRole('button', { name: `Hapus ${nama}` }).click();
await admin.locator('.notice-success', { hasText: 'dihapus' }).waitFor();
lulus('peta kata kunci tampil, dan iklan tanpa pesanan bisa dihapus');

assert.deepEqual(galat, []);
await browser.close();
console.log('Semua uji beranda dan iklan lulus.');
