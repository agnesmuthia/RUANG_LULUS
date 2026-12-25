// Pengujian simulasi singkat di halaman CPNS. Prasyarat: soal Paket 1 sudah diimpor, dan paketnya sudah terbit.
//
//     ALAMAT=http://localhost:8099 node tests/uji-coba.mjs

import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const ALAMAT = process.env.ALAMAT ?? 'http://localhost:8099';
const GAMBAR = process.env.GAMBAR ?? '';
const browser = await chromium.launch();
const galat = [];

const buka = async (width, height) => {
  const page = await browser.newPage({ viewport: { width, height } });
  page.on('pageerror', (e) => galat.push(e.message));
  await page.clock.install();
  await page.goto(`${ALAMAT}/ruang/asn/cpns/`);
  return page;
};
const jawab = (page) => page.locator('.rl-ujian-soal:visible .rl-ujian-opsi label').first().click();
const potret = (page, nama, fullPage = false) => GAMBAR && page.screenshot({ path: `${GAMBAR}/coba-${nama}.png`, fullPage });
const lulus = (teks) => console.log(`  lulus  ${teks}`);

for (const [width, height] of [[1280, 850], [390, 844]]) {
  const page = await buka(width, height);
  await potret(page, `${width}-awal`, true);
  assert.equal(await page.locator('[data-soal]').count(), 45);
  assert.match(await page.locator('.rl-coba > header').innerText(), /45 soal dalam 40 menit: 15 TWK, 15 TIU, dan 15 TKP/);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `melebar pada ${width}px`);
  assert.equal(await page.locator('.rl-coba [data-bahas]:not(:empty), .rl-coba .is-kunci').count(), 0);
  assert.equal(await page.locator('#latihan').count(), 0);
  await page.clock.runFor(60_000);
  assert.equal(await page.locator('[data-waktu]').innerText(), '40.00');

  for (let i = 0; i < 44; i++) {
    if (i !== 3) await jawab(page);
    if (i === 20) await potret(page, `${width}-tengah`);
    await page.click('[data-maju]');
  }
  await page.click('.rl-coba [data-maju]');
  assert.match(await page.locator('.rl-coba [data-ringkas]').innerText(), /Masih ada 2 soal/);
  await page.click('.rl-coba [data-yakin]');
  await page.locator('[data-hasil-coba]').waitFor();
  const hasil = await page.locator('[data-hasil-coba]').innerText();
  assert.match(hasil, /dari 225 poin/);
  assert.equal(hasil.match(/\d+ benar, \d+ salah, \d+ kosong/g).length, 2);
  assert.equal(await page.locator('.rl-coba [data-bahas]:not(:empty)').count(), 45);
  await page.locator('[data-ke]').nth(3).click();
  assert.ok(await page.getByRole('heading', { name: 'Tidak dijawab' }).isVisible());
  await page.locator('[data-ke]').nth(40).click();
  assert.match(await page.locator('.rl-ujian-soal:visible [data-bahas] h3').innerText(), /Skormu [1-5] dari 5/);
  await page.locator('[data-hasil-coba]').scrollIntoViewIfNeeded();
  await potret(page, `${width}-hasil`);
  await page.close();
  lulus(`satu rangkaian 45 soal, nilai, dan pembahasan pada ${width}px`);
}

const page = await buka(1280, 850);
await jawab(page);
await page.clock.runFor(30 * 60_000);
await page.reload();
assert.match(await page.locator('[data-bar]').innerText(), /1 dari 45/);
assert.match(await page.locator('[data-waktu]').innerText(), /^(10\.0|09\.5)/);
lulus('memuat ulang halaman tidak menghapus jawaban dan tidak menambah waktu');
await page.route('**/v1/coba/**', (rute) => rute.abort());
await page.clock.runFor(11 * 60_000);
await page.getByText('Belum bisa menilai').waitFor();
assert.ok(await page.locator('.rl-coba input').first().isDisabled());
await page.unroute('**/v1/coba/**');
await page.click('.rl-coba [data-kumpulkan]');
await page.locator('[data-hasil-coba]').waitFor();
lulus('waktu habis: jawaban terkunci, terkumpul sendiri, dan bisa dikirim ulang setelah internet putus');

const premium = await page.locator('.rl-paket.is-premium').innerText();
const pro = await page.locator('.rl-paket.is-pro').innerText();
assert.match(premium, /30 paket soal[\s\S]*Rp35\.000 per bulan[\s\S]*Paket 11 sampai 30 segera hadir/);
assert.match(pro, /55 paket soal[\s\S]*Paket 31 sampai 55 segera hadir/);
assert.equal(await page.locator('.rl-coba .rl-materi-soal').count(), 45);
assert.equal(await page.locator('.rl-coba .rl-materi-soal b + small').count(), 45);
lulus('Premium dan Pro terpisah dengan jumlah paketnya, dan setiap soal menyebut materinya');
await page.goto(`${ALAMAT}/simulasi/`);
assert.equal(await page.locator('.rl-paket.is-free .rl-paket-jumlah strong').innerText(), '1 paket CPNS');
assert.match(await page.locator('.rl-paket.is-pro').innerText(), /55 paket CPNS[\s\S]*CPNS Paket 31 sampai 55 segera hadir/);
lulus('halaman Simulasi menyebut nama ujian pada jumlah paket');

await browser.close();
assert.deepEqual(galat, []);
console.log('Simulasi singkat lulus tanpa galat JavaScript.');
