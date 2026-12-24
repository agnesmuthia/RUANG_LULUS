/**
 * Pojok Ilmu dan halaman Hubungi kami di browser, pada situs uji yang baru dipasang.
 *
 *   ALAMAT=http://ruang-lulus.local EMAIL_LOG=/lokasi/log.jsonl ADMIN=admin SANDI=... node tests/uji-pojok.mjs
 */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', EMAIL_LOG, ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const buka = async () => {
  const halaman = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
  halaman.on('pageerror', (error) => galat.push(error.message));
  return halaman;
};
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/pojok-${nama}.png`, fullPage: true });
const lulus = (label) => console.log(`  lulus  ${label}`);
const admin = await buka();
const tamu = await buka();

await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', ADMIN);
await admin.fill('#user_pass', SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');

await tamu.goto(`${ALAMAT}/pojok-ilmu/`);
await tamu.getByText('Tulisan pertama sedang disiapkan').waitFor();
await potret(tamu, 'kosong');

// Menulis seperti pengelola: judul, isi, rubrik, lalu terbit.
await admin.goto(`${ALAMAT}/wp-admin/post-new.php?post_type=rl_ilmu`);
const kanvas = async () => (await admin.locator('iframe[name="editor-canvas"]').count()) ? admin.frameLocator('iframe[name="editor-canvas"]') : admin;
await admin.locator('.edit-post-layout, .editor-editor-interface').first().waitFor();
await admin.waitForTimeout(1500);
const tutup = admin.locator('.components-modal__header button').first();
if (await tutup.count()) await tutup.click();
const isi = await kanvas();
await isi.locator('.wp-block-post-title').click();
await admin.keyboard.type('Tulisan uji sejarah');
await isi.locator('p.wp-block-paragraph, p[data-type="core/paragraph"]').first().click();
await admin.keyboard.type('Pembuka tulisan uji.');
if (GAMBAR) await admin.screenshot({ path: `${GAMBAR}/pojok-editor.png` });
await admin.getByRole('tab', { name: 'Tulisan', exact: true }).click();
const rubrik = admin.getByRole('button', { name: 'Rubrik', exact: true });
if ((await rubrik.getAttribute('aria-expanded')) !== 'true') await rubrik.click();
await admin.getByRole('checkbox', { name: 'Sejarah' }).check();
await admin.getByRole('button', { name: 'Publish', exact: true }).first().click();
await admin.locator('.editor-post-publish-panel').getByRole('button', { name: 'Publish', exact: true }).click();
await admin.locator('.post-publish-panel__postpublish').first().waitFor();
lulus('tulisan baru terbit lewat editor');

await tamu.goto(`${ALAMAT}/`);
await tamu.locator('.rl-nav > ul a', { hasText: 'Pojok Ilmu' }).click();
await tamu.getByRole('heading', { name: 'Tulisan uji sejarah' }).waitFor();
assert.equal(await tamu.locator('meta[name="robots"][content*="noindex"]').count(), 0);
await tamu.locator('.rl-ilmu-pilih a', { hasText: 'Sejarah' }).click();
await tamu.waitForURL('**/pojok-ilmu/rubrik/sejarah/');
await tamu.getByRole('heading', { name: 'Tulisan uji sejarah' }).click();
await tamu.waitForURL('**/pojok-ilmu/tulisan-uji-sejarah/');
assert.equal(await tamu.locator('.rl-konten > :is(p, h2):empty:visible').count(), 0);
await tamu.getByText('Pembuka tulisan uji.').waitFor();
lulus('menu, rubrik, dan halaman tulisan');

await potret(tamu, 'tulisan');

const kirim = async (pesan, email = '', perihal = 'Minta contoh soal') => {
  await tamu.goto(`${ALAMAT}/kontak/`);
  await tamu.selectOption('#rl-exam', { label: 'CPNS' });
  await tamu.locator('.rl-pilih-baris label', { hasText: perihal }).click();
  await tamu.fill('#rl-message', pesan);
  await tamu.fill('#rl-reply_email', email);
  await tamu.getByRole('button', { name: 'Kirim pesan' }).click();
};
await kirim('Lihat https://contoh.example/promo sekarang');
await tamu.getByText('Tulis tanpa tautan').waitFor();
assert.match(await tamu.inputValue('#rl-message'), /promo/);
assert.equal(await tamu.locator('#rl-exam option:checked').textContent(), 'CPNS');
await potret(tamu, 'formulir');
await kirim('Soal deret angka <b>tiga kolom</b> "kotak"', 'pengirim@example.com');
await tamu.getByText('Pesanmu sudah kami terima').waitFor();
await potret(tamu, 'terkirim');
lulus('tautan ditolak, permintaan yang benar diterima');

await tamu.goto(`${ALAMAT}/kontak/?perihal=soal`);
assert.ok(await tamu.locator('input[value="soal"]').isChecked());
await kirim(`Tombolnya tidak jalan di ${ALAMAT}/simulasi/ sejak pagi`, '', 'Menyampaikan keluhan');
await tamu.getByText('Pesanmu sudah kami terima').waitFor();
lulus('keluhan boleh memuat alamat halaman situs ini');

// Bot mengisi kolom jebakan.
await tamu.goto(`${ALAMAT}/kontak/`);
await tamu.locator('.rl-pilih-baris label').first().click();
await tamu.fill('#rl-message', 'Pesan dari bot jebakan');
await tamu.evaluate(() => { document.querySelector('#rl-website').value = 'x'; });
await tamu.getByRole('button', { name: 'Kirim pesan' }).click();
await tamu.getByText('Pesanmu sudah kami terima').waitFor();

if (EMAIL_LOG) {
  const surat = (await readFile(EMAIL_LOG, 'utf8')).trim().split('\n').map((baris) => JSON.parse(baris)).filter(({ subject }) => /^(Permintaan contoh soal|Keluhan|Pertanyaan)/.test(subject));
  assert.equal(surat.length, 2);
  assert.match(surat[1].subject, /^Keluhan: CPNS/);
  assert.deepEqual(surat[1].headers, []);
  assert.match(surat[0].subject, /CPNS/);
  assert.match(surat[0].message, /deret angka/);
  assert.deepEqual(surat[0].headers, ['Reply-To: pengirim@example.com']);
  lulus('email masuk ke pengelola, pesan bot tidak dikirim');
}

await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-pesan`);
assert.equal(await admin.locator('.widefat tbody tr').count(), 2);
assert.match(await admin.locator('.widefat tbody').textContent(), /deret angka/);
assert.equal(await admin.getByText('Email tidak terkirim').count(), 0);
if (GAMBAR) await admin.screenshot({ path: `${GAMBAR}/pojok-pesan.png` });
await admin.getByRole('button', { name: 'Tandai selesai' }).first().click();
await admin.getByText('Pesan ditandai selesai.').waitFor();
assert.equal(await admin.locator('#adminmenu .awaiting-mod', { hasText: '1' }).filter({ visible: true }).count(), 1);
lulus('daftar pesan di wp-admin');

for (const lebar of [320, 390, 1240, 1280]) {
  await tamu.setViewportSize({ width: lebar, height: 800 });
  for (const alamat of ['/pojok-ilmu/', '/pojok-ilmu/tulisan-uji-sejarah/', '/kontak/']) {
    await tamu.goto(ALAMAT + alamat);
    assert.ok(await tamu.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${alamat} melebar pada ${lebar}`);
  }
}
lulus('tidak ada halaman yang melebar');
assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian lulus.');
