// Pengujian panduan SKD CPNS: contoh soal, kisi-kisi, passing grade, dan kalkulator nilai.
// Prasyarat: soal Paket 1 dan simulasinya sudah terbit, dan materi TWK, TIU, serta TKP sudah terbit.
//
//     ALAMAT=http://localhost:8099 node tests/uji-panduan.mjs

import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const ALAMAT = process.env.ALAMAT ?? 'http://localhost:8099';
const GAMBAR = process.env.GAMBAR ?? '';
const browser = await chromium.launch();
const galat = [];
const lulus = (teks) => console.log(`  lulus  ${teks}`);
const HALAMAN = ['contoh-soal-twk-cpns', 'contoh-soal-tiu-cpns', 'contoh-soal-tkp-cpns', 'kisi-kisi-skd-cpns', 'passing-grade-skd-cpns'];

for (const [width, height] of [[1280, 900], [360, 740]]) {
  const page = await browser.newPage({ viewport: { width, height } });
  page.on('pageerror', (e) => galat.push(e.message));

  for (const alamat of [...HALAMAN, 'ruang/asn/cpns', 'ruang/asn/cpns/twk']) {
    await page.goto(`${ALAMAT}/${alamat}/`);
    const lebih = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(lebih <= 0, `${alamat} melebar ${lebih}px pada ${width}px`);
    assert.equal(await page.locator('h1').count(), 1);
    assert.equal(await page.locator('meta[name="robots"][content*="noindex"]').count(), 0);
    const judul = (await page.title()).split(' | ')[0];
    const deskripsi = await page.locator('meta[name="description"]').getAttribute('content');
    assert.ok(judul.length <= 60 && /CPNS 2026/.test(judul), judul);
    assert.ok(deskripsi.length >= 70 && deskripsi.length <= 160 && !deskripsi.endsWith('…'), `${alamat}: ${deskripsi.length}`);
    const skema = await page.locator('script[type="application/ld+json"]').allInnerTexts();
    assert.ok(skema.some((isi) => JSON.parse(isi)['@type'] === 'BreadcrumbList'), alamat);
  }
  lulus(`judul, deskripsi, dan lebar halaman pada ${width}px`);

  for (const bidang of ['twk', 'tiu', 'tkp']) {
    await page.goto(`${ALAMAT}/contoh-soal-${bidang}-cpns/`);
    const soal = page.locator('.rl-contoh-soal > li');
    assert.equal(await soal.count(), 15);
    assert.equal(await page.locator('.rl-bahas-kunci:visible').count(), 0);
    await soal.first().locator('summary').click();
    assert.match(await soal.first().locator('.rl-bahas-kunci').innerText(), bidang === 'tkp' ? /^Skor: A = [1-5], / : /^Kunci: [A-E]$/);
    const kunci = await page.locator('.rl-bahas-kunci').allTextContents();
    assert.ok(new Set(kunci).size > 2, 'letak kunci seharusnya beragam');
    assert.equal(await page.locator('.rl-lanjut-panduan a[href*="/contoh-soal-"]').count(), 2);
  }
  lulus(`contoh soal tertutup dulu, lalu menampilkan kunci atau skor pada ${width}px`);

  await page.goto(`${ALAMAT}/passing-grade-skd-cpns/`);
  const hitung = async (twk, tiu, tkp, formasi = 0) => {
    await page.fill('[name="twk"]', twk);
    await page.fill('[name="tiu"]', tiu);
    await page.fill('[name="tkp"]', tkp);
    await page.selectOption('[name="formasi"]', { index: formasi });
    await page.getByRole('button', { name: 'Hitung' }).click();
    return page.locator('[data-hasil]').innerText();
  };
  assert.match(await hitung('65', '80', '166'), /^Total 311, melewati passing grade/);
  assert.match(await hitung('150', '75', '225'), /belum melewati[\s\S]*TIU 75, kurang 5 dari batas 80/);
  assert.match(await hitung('60', '85', '166', 1), /^Total 311, melewati passing grade/);
  assert.match(await hitung('60', '80', '180', 1), /belum melewati[\s\S]*TIU 80, kurang 5/);
  assert.match(await hitung('60', '60', '165', 2), /belum melewati[\s\S]*Total 285, kurang 1/);
  assert.match(await hitung('71', '80', '166'), /TWK dengan angka 0 sampai 150, kelipatan 5/);
  assert.match(await hitung('70', '', '166'), /TIU dengan angka 0 sampai 175/);
  assert.match(await hitung('70', '80', '226'), /TKP dengan angka 0 sampai 225/);
  lulus(`kalkulator nilai umum dan kebutuhan khusus pada ${width}px`);

  await page.goto(`${ALAMAT}/ruang/asn/cpns/`);
  assert.equal(await page.locator('h1').innerText(), 'Materi dan simulasi CAT CPNS 2026');
  assert.equal(await page.locator('.rl-bekal .rl-tautan-panduan a').count(), 8);
  const urutan = await page.evaluate(() => ['#materi', '#coba', '#pilih-paket', '.rl-bekal', '.rl-tanya'].map((s) => document.querySelector(s).getBoundingClientRect().top));
  assert.deepEqual(urutan, [...urutan].sort((a, b) => a - b));
  assert.deepEqual(await page.locator('#materi .rl-bidang a').allInnerTexts(), ['Pengantar', 'TWK', 'TIU', 'TKP']);
  assert.deepEqual((await page.locator('.rl-nav > ul > li').evaluateAll((daftar) => daftar.map((li) => (li.querySelector('summary') ?? li).textContent))).slice(0, 3).map((teks) => teks.trim()), ['Beranda', 'Materi', 'CPNS']);
  await page.getByRole('link', { name: 'Lanjutkan materi lengkap sesuai kisi-kisi' }).click();
  await page.waitForURL('**/cpns/twk/#materi');
  for (const bidang of ['TWK', 'TIU', 'TKP']) {
    assert.equal(await page.locator('.rl-bidang a[aria-current]').innerText(), bidang);
    const lanjut = page.getByRole('link', { name: /^Lanjut ke materi/ });
    if (bidang === 'TKP') assert.equal(await lanjut.count(), 0);
    else await Promise.all([page.waitForURL(`**/cpns/${bidang === 'TWK' ? 'tiu' : 'tkp'}/#materi`), lanjut.click()]);
  }
  await page.goto(`${ALAMAT}/materi/?ujian=cpns`);
  assert.deepEqual(await page.locator('.rl-materi-lanjut a').allInnerTexts(), ['Lanjutkan materi lengkap sesuai kisi-kisi', 'Kerjakan paket soal CPNS']);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  if (GAMBAR) await page.locator('.rl-materi-lanjut').screenshot({ path: `${GAMBAR}/lanjut-${width}.png` });
  await page.locator('.rl-materi-lanjut a').first().click();
  await page.locator('.rl-materi-lanjut a', { hasText: 'Lanjut ke materi TIU' }).click();
  await page.locator('.rl-materi-lanjut a', { hasText: 'Lanjut ke materi TKP' }).click();
  await page.waitForURL('**/materi/?ujian=cpns&bidang=tkp');
  assert.deepEqual(await page.locator('.rl-materi-lanjut a').allInnerTexts(), ['Kerjakan paket soal CPNS']);
  await page.goto(`${ALAMAT}/ruang/asn/cpns/twk/`);
  assert.ok(await page.evaluate(() => document.querySelector('#materi').getBoundingClientRect().top < document.querySelector('#paket').getBoundingClientRect().top));
  lulus(`materi paling atas, lalu simulasi, paket, dan panduan pada ${width}px`);
  await page.close();
}

await browser.close();
assert.deepEqual(galat, []);
console.log('Panduan SKD CPNS lulus tanpa galat JavaScript.');
