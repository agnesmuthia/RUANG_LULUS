// Menu CPNS di kepala situs. Jalankan setelah Paket 1 CPNS terbit: ALAMAT=http://localhost:8099 node tests/uji-menu.mjs
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const alamat = process.env.ALAMAT ?? 'http://localhost:8099';
const browser = await chromium.launch();
const galat = [];

const bukaHalaman = async (opsi) => {
  const page = await (await browser.newContext(opsi)).newPage();
  page.on('pageerror', (e) => galat.push(e.message));
  return page;
};
const cobaTerlihat = (page) => page.waitForFunction(() => {
  const { top } = document.getElementById('coba').getBoundingClientRect();
  return top >= -5 && top < innerHeight / 2;
});

// Komputer: cukup mengarahkan kursor.
const page = await bukaHalaman({ viewport: { width: 1300, height: 900 } });
await page.goto(alamat);
const cpns = page.locator('.rl-nav > ul .rl-turun').filter({ has: page.locator('summary', { hasText: 'CPNS' }) });
const nama = cpns.locator('summary');
await nama.hover();
assert.deepEqual(await cpns.locator('a').evaluateAll((daftar) => daftar.map((a) => a.firstChild.textContent.trim())), ['SKD', 'SKB', 'Materi']);
assert.ok(await cpns.getByText('SKD', { exact: false }).first().isVisible());
await nama.click();
assert.ok(await cpns.evaluate((d) => d.open), 'klik mouse tidak menutup daftar yang dibuka kursor');

// Kursor melewati celah menuju daftar dengan pelan.
const kotak = await nama.boundingBox();
await page.mouse.move(kotak.x + 20, kotak.y + kotak.height + 5);
await page.waitForTimeout(400);
assert.ok(await cpns.evaluate((d) => d.open), 'daftar tetap terbuka saat kursor di celah');
await page.screenshot({ path: 'shots/menu-cpns.png' });

// Berpindah ke menu lain menutup yang pertama, dan pergi dari menu menutup semuanya.
await page.locator('.rl-nav > ul summary', { hasText: 'TKA' }).hover();
assert.equal(await page.locator('.rl-nav > ul details[open]').count(), 1);
await page.mouse.move(400, 700);
await page.waitForFunction(() => !document.querySelector('.rl-nav > ul details[open]'));

// SKD langsung ke simulasi gratis, dan jawabannya bisa dipilih tanpa masuk.
await nama.hover();
await cpns.locator('a', { hasText: 'SKD' }).first().click();
await page.waitForURL('**/asn/cpns/#coba');
await cobaTerlihat(page);
assert.ok(await page.locator('#coba .rl-ujian-soal').first().isVisible());
await page.screenshot({ path: 'shots/menu-skd.png' });

// Diklik lagi dari halaman yang sama: tetap ke simulasi, dan menunya tertutup.
await page.evaluate(() => scrollTo(0, 0));
await nama.hover();
await cpns.locator('a', { hasText: 'SKD' }).first().click();
await cobaTerlihat(page);
assert.equal(await cpns.evaluate((d) => d.open), false);

await page.evaluate(() => scrollTo(0, 0));
await nama.hover();
await cpns.locator('a', { hasText: 'Materi' }).click();
await page.waitForURL('**/materi/?ujian=cpns');
await page.screenshot({ path: 'shots/menu-materi.png' });

// Papan ketik.
await nama.focus();
await page.mouse.move(400, 700);
await page.keyboard.press('Enter');
assert.ok(await cpns.evaluate((d) => d.open));
await page.keyboard.press('Escape');
assert.equal(await cpns.evaluate((d) => d.open), false);

// HP: ketuk.
const hp = await bukaHalaman({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });
await hp.goto(`${alamat}/ruang/asn/cpns/`);
await hp.locator('.rl-menu > summary').tap();
await hp.locator('.rl-menu .rl-turun > summary', { hasText: 'CPNS' }).tap();
await hp.screenshot({ path: 'shots/menu-hp.png' });
await hp.locator('.rl-menu .rl-turun a', { hasText: 'SKD' }).first().tap();
await cobaTerlihat(hp);
assert.equal(await hp.locator('.rl-menu').evaluate((d) => d.open), false);

assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian menu lulus.');
