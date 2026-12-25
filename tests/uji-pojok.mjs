/**
 * Materi, harga langganan, dan halaman Hubungi kami di browser, pada situs uji yang baru dipasang.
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
await tamu.waitForURL('**/materi/');
await tamu.getByRole('heading', { name: 'Materi CPNS sedang disiapkan' }).waitFor();
await tamu.goto(`${ALAMAT}/pojok-ilmu/rubrik/sejarah/`);
await tamu.waitForURL('**/materi/');
const nama = await tamu.locator('.rl-banding h3').allTextContents();
assert.deepEqual(nama, ['Gratis', 'Premium', 'Pro']);
await potret(tamu, 'kosong');
lulus('alamat lama Pojok Ilmu sampai ke halaman Materi');

// Menulis seperti pengelola: judul, isi, batas gratis, ujiannya, lalu terbit.
await admin.goto(`${ALAMAT}/wp-admin/post-new.php?post_type=rl_ilmu`);
const kanvas = async () => (await admin.locator('iframe[name="editor-canvas"]').count()) ? admin.frameLocator('iframe[name="editor-canvas"]') : admin;
await admin.locator('.edit-post-layout, .editor-editor-interface').first().waitFor();
await admin.waitForTimeout(1500);
const tutup = admin.locator('.components-modal__header button').first();
if (await tutup.count()) await tutup.click();
const isi = await kanvas();
await isi.locator('.wp-block-post-title').click();
await admin.keyboard.type('Materi uji Pancasila');
await isi.locator('p.wp-block-paragraph, p[data-type="core/paragraph"]').first().click();
await admin.keyboard.type('Pembuka materi uji.');
if (GAMBAR) await admin.screenshot({ path: `${GAMBAR}/pojok-editor.png` });
await admin.keyboard.press('Enter');
await admin.keyboard.type('/more');
await admin.getByRole('option', { name: 'More', exact: true }).click();
await admin.keyboard.press('Enter');
await admin.keyboard.type('Isi rahasia member.');
await admin.getByRole('tab', { name: 'Materi', exact: true }).click();
assert.equal(await admin.getByRole('button', { name: 'Rubrik', exact: true }).count(), 0);
const kategori = admin.getByRole('button', { name: 'Kategori Ujian', exact: true });
if ((await kategori.getAttribute('aria-expanded')) !== 'true') await kategori.click();
await admin.getByRole('checkbox', { name: 'Pancasila' }).check();
await admin.getByRole('button', { name: 'Publish', exact: true }).first().click();
await admin.locator('.editor-post-publish-panel').getByRole('button', { name: 'Publish', exact: true }).click();
await admin.locator('.post-publish-panel__postpublish').first().waitFor();
lulus('materi baru terbit lewat editor');

await tamu.goto(`${ALAMAT}/`);
await tamu.locator('.rl-nav > ul > li > a', { hasText: /^\s*Materi\s*$/ }).click();
await tamu.locator('.rl-pilah a', { hasText: 'PPPK' }).click();
await tamu.getByRole('heading', { name: 'Materi PPPK sedang disiapkan' }).waitFor();
await tamu.locator('.rl-pilah a', { hasText: 'CPNS' }).click();
await tamu.locator('.rl-bidang a', { hasText: 'TIU' }).click();
await tamu.getByRole('heading', { name: 'Materi CPNS TIU sedang disiapkan' }).waitFor();
// Klik TWK langsung menampilkan isi semua materinya. Bawaannya terbuka penuh, tanpa ajakan menjadi member.
await tamu.locator('.rl-bidang a', { hasText: 'TWK' }).click();
await tamu.getByText('Isi rahasia member.').waitFor();
assert.equal(await tamu.locator('.rl-tanda, .rl-pelajaran-kunci').count(), 0);
await potret(tamu, 'materi-terbuka');
const bukaMateri = async (buka) => {
  await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-pengaturan`);
  await admin.getByLabel('Buka semua materi untuk semua orang').setChecked(buka);
  await admin.locator('#submit').click();
  await admin.waitForLoadState();
};
await bukaMateri(false);
await tamu.reload();
await tamu.locator('.rl-tanda', { hasText: 'Sebagian gratis' }).waitFor();
await tamu.getByText('Pembuka materi uji.').waitFor();
await tamu.getByText('Lanjutannya untuk member.').waitFor();
assert.ok(!(await tamu.content()).includes('Isi rahasia member.'));
assert.equal(await tamu.locator('meta[name="robots"][content*="noindex"]').count(), 0);
await tamu.goto(`${ALAMAT}/ruang/asn/cpns/twk/`);
await tamu.getByText('Pembuka materi uji.').waitFor();
assert.equal(await tamu.locator('.rl-kartu-ujian').count(), 0);
assert.ok(!(await tamu.content()).includes('Isi rahasia member.'));
await admin.goto(`${ALAMAT}/materi/?ujian=cpns&bidang=twk`);
await admin.getByText('Isi rahasia member.').waitFor();
await tamu.goto(`${ALAMAT}/pojok-ilmu/materi-uji-pancasila/`);
assert.ok(!(await tamu.content()).includes('Isi rahasia member.'));
assert.equal(await tamu.locator('.rl-konten > :is(p, h2):empty:visible').count(), 0);
await tamu.getByText('Pembuka materi uji.').waitFor();
await bukaMateri(true);
await tamu.reload();
await tamu.getByText('Isi rahasia member.').waitFor();
lulus('menu, pilihan ujian, materi terbuka, dan batas member bila dinyalakan lagi');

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

await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-paket`);
await admin.getByLabel('Harga Premium bulanan', { exact: true }).fill('40.000');
await admin.getByLabel('Harga diskon Premium bulanan').fill('50000');
await admin.getByRole('button', { name: 'Simpan harga' }).click();
await admin.getByText('harga diskon harus di bawah harga biasa').waitFor();
await admin.getByLabel('Harga Premium bulanan', { exact: true }).fill('40.000');
await admin.getByLabel('Harga diskon Premium bulanan').fill('30000');
await admin.getByRole('button', { name: 'Simpan harga' }).click();
await admin.getByText('Harga disimpan.').waitFor();
if (GAMBAR) await admin.screenshot({ path: `${GAMBAR}/pojok-harga.png` });
await tamu.goto(`${ALAMAT}/`);
const premium = (await tamu.locator('#paket .is-premium').textContent()).replace(/\s+/g, ' ');
assert.match(premium, /Rp40\.000 Rp30\.000 per bulan Rp99\.000 per tahun/);
assert.match(await tamu.locator('#paket .is-pro').textContent(), /Rp59\.000[\s\S]*Rp149\.000/);
lulus('harga diubah di wp-admin dan tampil di beranda');

for (const lebar of [320, 390, 1240, 1280]) {
  await tamu.setViewportSize({ width: lebar, height: 800 });
  for (const alamat of ['/', '/materi/', '/materi/?ujian=akpol', '/pojok-ilmu/materi-uji-pancasila/', '/kontak/']) {
    await tamu.goto(ALAMAT + alamat);
    assert.ok(await tamu.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${alamat} melebar pada ${lebar}`);
  }
}
lulus('tidak ada halaman yang melebar');
assert.deepEqual(galat, []);
await browser.close();
console.log('Semua pengujian lulus.');
