// Pengujian SEO Harian dan iklan di browser. Prasyarat: ada materi TWK dan satu materi lain yang sudah terbit.
// Jalankan HANYA di situs uji, karena pengaturan iklan dan SEO-nya diubah.
//
//     ALAMAT=http://localhost:8099 ADMIN=admin SANDI=... node tests/uji-seo.mjs

import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const ALAMAT = process.env.ALAMAT ?? 'http://localhost:8099';
const GAMBAR = process.env.GAMBAR ?? '';
const SEO = `${ALAMAT}/wp-admin/admin.php?page=rl-seo`;
const IKLAN = `${ALAMAT}/wp-admin/admin.php?page=rl-iklan`;
const TWK = `${ALAMAT}/ruang/asn/cpns/twk/`;
const browser = await chromium.launch();
const galat = [];
const lulus = (teks) => console.log(`  lulus  ${teks}`);
const potret = (page, nama) => GAMBAR && page.screenshot({ path: `${GAMBAR}/seo-${nama}.png` });

const admin = await browser.newPage({ viewport: { width: 1280, height: 900 } });
admin.on('pageerror', (e) => galat.push(e.message));
await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', process.env.ADMIN ?? 'admin');
await admin.fill('#user_pass', process.env.SANDI);
await admin.click('#wp-submit');
await admin.locator('#rl-seo').waitFor();
lulus('ringkasan tampil di Dashboard');

await admin.goto(SEO);
if (await admin.getByRole('button', { name: 'Matikan' }).count()) await admin.getByRole('button', { name: 'Matikan' }).click();
await admin.getByRole('button', { name: 'Nyalakan' }).click();
assert.match(await admin.innerText('.notice-success'), /menyala/);
assert.match(await admin.innerText('.rl-number'), /Menyala/);
const buka = admin.locator('details:has(button)');
if (await buka.count()) {
  await buka.locator('summary').click();
  await buka.getByRole('button').click();
  assert.match(await admin.innerText('.notice-success'), /kategori dibuka/);
}
await potret(admin, 'harian');
lulus('alat harian bisa dinyalakan dan kategori bisa dibuka sekaligus');

const simpan = () => admin.getByRole('button', { name: 'Simpan' }).click();
await admin.goto(IKLAN);
await admin.fill('#rl-client', 'pub-1');
await admin.fill('#rl-slot', '');
await admin.check('[name="iklan[enabled]"]');
await simpan();
assert.match(await admin.innerText('.notice-error'), /tidak dikenali/);
assert.equal((await admin.request.get(`${ALAMAT}/ads.txt`)).status(), 404);
await admin.fill('#rl-client', 'ca-pub-1234567890123456');
await admin.fill('#rl-slot', '9876543210');
await admin.check('[name="iklan[enabled]"]');
await simpan();
assert.match(await admin.innerText('.rl-number'), /Menyala/);
assert.equal(await (await admin.request.get(`${ALAMAT}/ads.txt`)).text(), 'google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n');
await admin.goto(TWK);
assert.equal(await admin.locator('.rl-iklan.is-contoh').count(), 1);
lulus('nomor yang salah ditolak, ads.txt terbit, admin hanya melihat kotak contoh');

for (const [width, height] of [[1280, 900], [390, 844]]) {
  const page = await (await browser.newContext({ viewport: { width, height } })).newPage();
  page.on('pageerror', (e) => galat.push(e.message));
  await page.route(/googlesyndication/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
  const iklan = async (url) => {
    await page.goto(url);
    return page.locator('.rl-iklan').count();
  };

  assert.equal(await iklan(TWK), 1);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `melebar pada ${width}px`);
  await page.locator('.rl-iklan').scrollIntoViewIfNeeded();
  await potret(page, `iklan-${width}`);
  assert.equal(await iklan(`${ALAMAT}/materi/?ujian=cpns&bidang=twk`), 1);
  assert.equal(await page.getAttribute('link[rel=canonical]', 'href'), TWK);

  for (const path of ['/', '/simulasi/', '/ruang/asn/cpns/', '/masuk/', '/kontak/', '/tentang/']) {
    assert.equal(await iklan(ALAMAT + path), 0, path);
  }
  lulus(`iklan hanya di materi pada ${width}px`);
}

await admin.goto(IKLAN);
await admin.uncheck('[name="iklan[enabled]"]');
await simpan();
const tamu = await browser.newPage();
await tamu.goto(TWK);
assert.equal(await tamu.locator('.rl-iklan').count(), 0);
lulus('iklan hilang setelah dimatikan');

assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian lulus.');
