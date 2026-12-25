/**
 * Asisten belajar di browser, dengan penyedia tiruan. Tanpa internet dan tanpa biaya.
 * Prasyarat: tests/penyedia-ai-tiruan.php disalin ke mu-plugins, asisten dinyalakan dengan penyedia "tiruan",
 * Paket 1 CPNS terbit, akun Pro (PRO) berusia 18+ yang belum pernah berlatih, dan akun gratis (GRATIS).
 *
 *   ALAMAT=http://ruang-lulus.local PRO=email GRATIS=email SANDI=... node tests/uji-asisten.mjs
 */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', PRO = 's@example.com', GRATIS = 'g@example.com', SANDI = 'kalimat sandi coba', GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const lulus = (label) => console.log(`  lulus  ${label}`);
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/asisten-${nama}.png`, fullPage: true });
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
await gratis.goto(`${ALAMAT}/asisten/`);
await gratis.getByRole('heading', { name: 'Asisten belajar AI' }).waitFor();
assert.equal(await gratis.locator('[data-rl-asisten]').count(), 0);
lulus('akun gratis melihat penjelasannya saja');

const pro = await masuk(PRO);
await pro.goto(`${ALAMAT}/simulasi/`);
await pro.goto(`${ALAMAT}/jalur-belajar/?ujian=cpns`);
if (await pro.getByRole('button', { name: 'Mulai tes awal' }).count() === 0) {
  await pro.goto(`${ALAMAT}/profil/`);
  await pro.locator('label', { hasText: /^\s*CPNS\s*$/ }).click();
  await pro.getByRole('button', { name: 'Simpan perubahan' }).click();
  await pro.goto(`${ALAMAT}/jalur-belajar/?ujian=cpns`);
}
await pro.getByRole('button', { name: 'Mulai tes awal' }).click();
await pro.locator('.rl-ujian.is-siap').waitFor();
const jumlah = await pro.locator('[data-soal]').count();
for (let i = 0; i < jumlah; i += 1) {
  const kotak = pro.locator('[data-soal]:visible');
  await kotak.locator('.rl-ujian-opsi label').first().click();
  await kotak.locator('[data-periksa]').click();
  await kotak.locator('[data-bahas] h3').waitFor();
  if (i < jumlah - 1) await pro.locator('[data-maju]').click();
}
await pro.locator('[data-kumpulkan]').click();
await pro.locator('[data-yakin]').click();
await pro.waitForURL('**/hasil/**');

const soal = pro.locator('.rl-bahas.is-salah:has([data-rl-asisten])').first();
await soal.locator('summary').first().click();
const tanya = soal.locator('[data-rl-asisten]');
for (const nama of ['Jelaskan lebih mudah', 'Kenapa jawabanku keliru?', 'Beri contoh serupa']) {
  await tanya.getByRole('button', { name: nama }).click();
  await tanya.locator('[data-jawab] small').waitFor();
  assert.match(await tanya.locator('[data-jawab]').innerText(), /gagasan utamanya[\s\S]*AI/);
}
lulus('tiga bantuan di bawah pembahasan soal');
if (GAMBAR) await tanya.screenshot({ path: `${GAMBAR}/asisten-soal.png` });

const benar = pro.locator('.rl-bahas.is-benar [data-rl-asisten]');
if (await benar.count()) assert.equal(await benar.first().locator('[data-bantuan=kekeliruan]').count(), 0);
lulus('soal yang benar tidak menawarkan penjelasan kekeliruan');

await pro.goto(`${ALAMAT}/asisten/`);
const sisa = Number(await pro.locator('[data-sisa]').innerText());
const wawancara = pro.locator('form[data-bantuan=wawancara]');
await wawancara.locator('textarea').fill('Saya memilih bidang ini karena ingin mengajar di daerah asal saya setelah lulus.');
await wawancara.getByRole('button', { name: 'Minta umpan balik' }).click();
await wawancara.locator('[data-jawab] small').waitFor();
assert.equal(Number(await pro.locator('[data-sisa]').innerText()), sisa - 1);
lulus('wawancara dijawab dan sisa jatah berkurang');
await pro.locator('form[data-bantuan=materi] button').click();
await pro.locator('form[data-bantuan=materi] [data-jawab] small').waitFor();
await muat(pro);
await potret(pro, 'halaman');
await pro.setViewportSize({ width: 360, height: 800 });
await muat(pro);
await potret(pro, 'hp');
lulus('halaman asisten muat di laptop dan HP');

await pro.route('**/asisten', (rute) => (rute.request().method() === 'POST' ? rute.abort() : rute.continue()));
await wawancara.getByRole('button', { name: 'Minta umpan balik' }).click();
await wawancara.getByText('Periksa internetmu').waitFor();
lulus('sambungan putus dijelaskan');

assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian lulus.');
