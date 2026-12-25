/**
 * Tantangan, lencana, avatar, dan papan peringkat di browser.
 * Prasyarat: Paket 1 CPNS terbit, akun Pro (PRO) dan akun gratis (GRATIS) yang belum ikut papan peringkat.
 *
 *   ALAMAT=http://ruang-lulus.local PRO=email GRATIS=email SANDI=... node tests/uji-pencapaian.mjs
 */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', PRO = 's@example.com', GRATIS = 'g@example.com', SANDI = 'kalimat sandi coba', GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const lulus = (label) => console.log(`  lulus  ${label}`);
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/pencapaian-${nama}.png`, fullPage: true });
const muat = async (halaman) => assert.ok(await halaman.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `melebar: ${halaman.url()}`);
const masuk = async (email) => {
  const halaman = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  halaman.on('pageerror', (error) => galat.push(error.message));
  await halaman.goto(`${ALAMAT}/masuk/`);
  await halaman.fill('[name=email]', email);
  await halaman.fill('[name=password]', SANDI);
  await halaman.locator('form:has([name=password]) button').last().click();
  await halaman.waitForURL('**/dasbor/**');
  return halaman;
};

const gratis = await masuk(GRATIS);
await gratis.locator('.rl-tantangan', { hasText: 'Tantangan harian' }).waitFor();
await potret(gratis, 'dasbor');
await muat(gratis);
lulus('dasbor menampilkan level dan tantangan harian');

await gratis.goto(`${ALAMAT}/pencapaian/?ujian=cpns`);
assert.equal(await gratis.getByRole('button', { name: 'Mulai Tantangan khusus Pro' }).count(), 0);
await gratis.getByRole('button', { name: 'Mulai Tantangan harian' }).click();
await gratis.locator('.rl-ujian.is-siap').waitFor();
assert.equal(await gratis.locator('[data-soal]').count(), 5);
for (let i = 0; i < 5; i += 1) {
  const kotak = gratis.locator('[data-soal]:visible');
  await kotak.locator('.rl-ujian-opsi label').first().click();
  await kotak.locator('[data-periksa]').click();
  await kotak.locator('[data-bahas] h3').waitFor();
  if (i < 4) await gratis.locator('[data-maju]').click();
}
await gratis.locator('[data-kumpulkan]').click();
await gratis.locator('[data-yakin]').click();
await gratis.waitForURL('**/hasil/**');
assert.match(await gratis.locator('.rl-dapat strong').innerText(), /^\+\d+ XP$/);
await gratis.locator('.rl-dapat', { hasText: 'Langkah pertama' }).waitFor();
await gratis.getByRole('link', { name: 'Tantangan lainnya' }).waitFor();
assert.ok(await gratis.locator('footer').first().isVisible(), 'halaman hasil terpotong');
await potret(gratis, 'hasil');
lulus('tantangan selesai, XP dan lencana baru tampil di hasil');

await gratis.goto(`${ALAMAT}/pencapaian/?ujian=cpns`);
assert.match(await gratis.locator('.rl-tantangan').first().innerText(), /Selesai, \d+ XP/);
await gratis.getByRole('button', { name: 'Penyu' }).click();
await gratis.waitForURL('**/pencapaian/**');
assert.equal(await gratis.getByRole('button', { name: 'Penyu' }).getAttribute('aria-pressed'), 'true');
assert.ok(await gratis.getByRole('button', { name: 'Cenderawasih' }).isDisabled());
await gratis.locator('.rl-avatar-pilih img').last().scrollIntoViewIfNeeded();
assert.ok(await gratis.locator('.rl-avatar-pilih img').evaluateAll((gambar) => Promise.all(gambar.map((satu) => satu.decode())).then(() => true)));
await potret(gratis, 'halaman');
lulus('avatar diganti, avatar level tinggi masih terkunci');

const pro = await masuk(PRO);
await pro.goto(`${ALAMAT}/papan-peringkat/`);
assert.equal((await pro.content()).includes('Budi Percobaan'), false);
await pro.getByRole('link', { name: 'Khusus Pro' }).click();
await gratis.goto(`${ALAMAT}/papan-peringkat/`);
assert.equal(await gratis.getByRole('link', { name: 'Khusus Pro' }).count(), 0);
await gratis.getByRole('button', { name: 'Ikut papan peringkat' }).click();
await gratis.locator('.is-kamu', { hasText: '(kamu)' }).waitFor();
const samaran = await gratis.locator('aside h2').innerText();
await potret(gratis, 'papan');
await pro.goto(`${ALAMAT}/papan-peringkat/`);
await pro.getByText(samaran, { exact: true }).waitFor();
await gratis.getByRole('button', { name: 'Ganti nama samaran' }).click();
await gratis.waitForFunction((lama) => document.querySelector('aside h2')?.textContent !== lama, samaran);
await gratis.getByRole('button', { name: 'Berhenti ikut' }).click();
await gratis.getByRole('button', { name: 'Ikut papan peringkat' }).waitFor();
lulus('ikut papan dengan nama samaran, ganti nama, lalu berhenti');

for (const lebar of [360, 768]) {
  await gratis.setViewportSize({ width: lebar, height: 800 });
  for (const alamat of ['dasbor', 'pencapaian', 'papan-peringkat']) {
    await gratis.goto(`${ALAMAT}/${alamat}/`);
    await muat(gratis);
    if (lebar === 360) await potret(gratis, `hp-${alamat}`);
  }
}
lulus('tidak ada halaman yang melebar di HP dan tablet');

assert.deepEqual(galat, []);
lulus('tidak ada galat JavaScript');
await browser.close();
