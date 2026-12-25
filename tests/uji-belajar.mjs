/**
 * Soal tersimpan, perkembangan, jalur belajar, dan laporan di browser.
 * Prasyarat: Paket 1 CPNS dan materinya terbit, akun Pro (PRO) dan akun gratis (GRATIS) yang belum pernah berlatih.
 *
 *   ALAMAT=http://ruang-lulus.local PRO=email GRATIS=email SANDI=... node tests/uji-belajar.mjs
 */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', PRO = 's@example.com', GRATIS = 'g@example.com', SANDI = 'kalimat sandi coba', GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const lulus = (label) => console.log(`  lulus  ${label}`);
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/belajar-${nama}.png`, fullPage: true });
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
/** Menjawab semua soal latihan dengan pilihan pertama, lalu mengumpulkan. */
const kerjakan = async (halaman) => {
  await halaman.locator('.rl-ujian.is-siap').waitFor();
  const jumlah = await halaman.locator('[data-soal]').count();
  for (let i = 0; i < jumlah; i += 1) {
    const kotak = halaman.locator('[data-soal]:visible');
    await kotak.locator('.rl-ujian-opsi label').first().click();
    await kotak.locator('[data-periksa]').click();
    await kotak.locator('[data-bahas] h3').waitFor();
    if (i < jumlah - 1) await halaman.locator('[data-maju]').click();
  }
  await halaman.locator('[data-kumpulkan]').click();
  await halaman.locator('[data-yakin]').click();
  await halaman.waitForURL('**/hasil/**');
  return jumlah;
};

const pro = await masuk(PRO);
await muat(pro);
await pro.locator('.rl-menu-belajar a', { hasText: 'Jalur belajar' }).click();
await pro.goto(`${ALAMAT}/jalur-belajar/?ujian=cpns`);
if (await pro.getByRole('button', { name: 'Mulai tes awal' }).count() === 0) {
  // Akun tanpa target dan riwayat harus memilih ujiannya dulu.
  await pro.goto(`${ALAMAT}/profil/`);
  await pro.locator('label', { hasText: /^\s*CPNS\s*$/ }).click();
  await pro.getByRole('button', { name: 'Simpan perubahan' }).click();
  await pro.goto(`${ALAMAT}/jalur-belajar/?ujian=cpns`);
}
await potret(pro, 'jalur-awal');
await pro.getByRole('button', { name: 'Mulai tes awal' }).click();
await pro.waitForURL('**/ujian/**');

// Simpan soal di tengah latihan, muat ulang, lalu pastikan masih tersimpan.
const simpan = pro.locator('[data-soal]:visible [data-rl-simpan]');
await simpan.click();
await pro.locator('[data-soal]:visible [data-rl-simpan][aria-pressed="true"]').waitFor();
await pro.reload();
assert.equal(await pro.locator('[data-rl-simpan][aria-pressed="true"]').count(), 1);
lulus('soal tersimpan saat latihan');
assert.equal(await kerjakan(pro), 20);
await potret(pro, 'hasil-tes-awal');
await pro.getByRole('link', { name: 'Lihat materi fokusmu' }).click();
assert.equal(await pro.locator('.rl-fokus').count(), 3);
await muat(pro);
await potret(pro, 'jalur-fokus');
lulus('tes awal menghasilkan tiga materi fokus');

const bacaan = pro.getByRole('button', { name: 'Tandai sudah dibaca' });
const belumDibaca = await bacaan.count();
if (belumDibaca > 0) {
  await bacaan.first().click();
  await pro.waitForURL('**#fokus');
  assert.equal(await bacaan.count(), belumDibaca - 1);
}
await pro.locator('.rl-fokus').first().getByRole('button', { name: 'Mulai', exact: true }).first().click();
await pro.waitForURL('**/ujian/**');
await kerjakan(pro);
await pro.getByRole('link', { name: 'Ke jalur belajar' }).click();
lulus('latihan bertahap kembali ke jalur belajar');

await pro.goto(`${ALAMAT}/perkembangan/`);
assert.ok(await pro.locator('.rl-kuasa-kepala').count() >= 3);
await muat(pro);
await potret(pro, 'perkembangan');
await pro.getByRole('button', { name: 'Ulangi soal yang belum tepat' }).click();
await pro.waitForURL('**/ujian/**');
await kerjakan(pro);
await pro.getByRole('link', { name: 'Lihat perkembanganmu' }).click();
lulus('soal yang belum tepat bisa diulang');

await pro.goto(`${ALAMAT}/soal-tersimpan/`);
await pro.locator('.rl-bahas summary').first().click();
assert.ok(await pro.locator('.rl-bahas-urai').first().isVisible());
await potret(pro, 'tersimpan');
await pro.locator('[data-rl-simpan]').first().click();
await pro.locator('[data-rl-simpan][aria-pressed="false"]').waitFor();
await pro.reload();
assert.ok(await pro.getByText('Belum ada soal yang kamu simpan').isVisible());
lulus('soal tersimpan bisa dibuka dan dihapus');

await pro.goto(`${ALAMAT}/laporan-belajar/`);
assert.ok(await pro.locator('.rl-laporan .rl-banding-skor').count() >= 1);
await muat(pro);
await potret(pro, 'laporan');
await pro.getByRole('button', { name: 'Kirim ke emailku' }).click();
await pro.getByRole('button', { name: 'Berhenti kirim email' }).click();
await pro.getByRole('button', { name: 'Kirim ke emailku' }).waitFor();
lulus('laporan tampil dan emailnya bisa dinyalakan atau dimatikan');

await pro.setViewportSize({ width: 360, height: 740 });
for (const alamat of ['dasbor', 'perkembangan', 'jalur-belajar', 'soal-tersimpan', 'laporan-belajar']) {
  await pro.goto(`${ALAMAT}/${alamat}/`);
  await muat(pro);
  await potret(pro, `hp-${alamat}`);
}
lulus('semua halaman muat di layar 360 piksel');

const gratis = await masuk(GRATIS);
for (const [alamat, terlarang] of [['jalur-belajar', '.rl-tahap'], ['laporan-belajar', '.rl-laporan'], ['perkembangan', '.rl-kuasa-materi']]) {
  await gratis.goto(`${ALAMAT}/${alamat}/`);
  assert.equal(await gratis.locator(terlarang).count(), 0, alamat);
  await potret(gratis, `gratis-${alamat}`);
}
lulus('akun gratis tidak mendapat isi berbayar');

assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian belajar lulus.');
