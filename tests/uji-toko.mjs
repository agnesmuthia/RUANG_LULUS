/**
 * Toko e-book dan voucher di browser, dari mengisi toko sampai mengunduh. Rekeningnya tiruan.
 *
 *   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-toko.mjs
 */
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const buka = async (lebar = 1280) => {
  const halaman = await (await browser.newContext({ viewport: { width: lebar, height: 800 }, deviceScaleFactor: 2 })).newPage();
  halaman.on('pageerror', (error) => galat.push(error.message));
  return halaman;
};
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/toko-${nama}.png`, fullPage: true });
const lulus = (label) => console.log(`  lulus  ${label}`);
const wpAdmin = (page) => `${ALAMAT}/wp-admin/admin.php?page=${page}`;
const pdf = (nama) => ({ name: nama, mimeType: 'application/pdf', buffer: Buffer.from(`%PDF-1.4\n% ${nama}\n%%EOF`) });
const muat = async (halaman) => assert.ok(await halaman.evaluate(() => document.documentElement.scrollWidth <= innerWidth), halaman.url());
const cap = Date.now();
const akun = `toko${cap}`;
const judul = `Peta Belajar TWK ${cap}`;
const admin = await buka();

await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', ADMIN);
await admin.fill('#user_pass', SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');
await admin.goto(`${ALAMAT}/wp-admin/user-new.php`);
await admin.fill('#user_login', akun);
await admin.fill('#email', `${akun}@example.com`);
await admin.fill('#pass1', 'kalimat sandi coba');
if (await admin.locator('.pw-weak').isVisible()) await admin.check('.pw-checkbox');
await admin.selectOption('#role', { label: 'Member' });
await admin.click('#createusersub');
await admin.waitForURL('**/users.php**');

// Pembelian dibuka dengan kunci tiruan. Salin tests/midtrans-tiruan.php ke mu-plugins situs uji.
await admin.goto(`${ALAMAT}/wp-admin/post-new.php?post_type=page`);
await admin.waitForFunction(() => window.wp?.apiFetch);
await admin.evaluate(async () => {
  const [halaman] = await wp.apiFetch({ path: '/wp/v2/pages?slug=syarat-layanan&status=draft,publish' });
  await wp.apiFetch({ path: `/wp/v2/pages/${halaman.id}`, method: 'POST', data: { status: 'publish', content: '<p>Ketentuan uji.</p>' } });
});
await admin.goto(wpAdmin('rl-pembayaran'));
await admin.fill('#rl-midtrans_key', 'Mid-server-uji');
await admin.getByLabel('Mode produksi (uang sungguhan)').check();
await admin.getByLabel('Buka pembelian untuk semua akun').check();
await admin.getByRole('button', { name: 'Simpan', exact: true }).click();
await admin.locator('.notice-success').waitFor();

await admin.goto(wpAdmin('rl-ebook'));
await admin.getByRole('link', { name: 'Tambah e-book' }).click();
await admin.fill('#rl-title', judul);
await admin.selectOption('#rl-term_id', { label: await admin.locator('#rl-term_id option', { hasText: 'CPNS' }).first().innerText().then((teks) => teks) });
await admin.fill('#rl-summary', 'Ringkasan semua materi TWK dengan contoh kasus dan latihan di akhir setiap bab.');
await admin.click('#rl-content-html').catch(() => {});
await admin.fill('#rl-content', 'E-book ini merangkum lima bidang TWK.\n\nSetiap bab ditutup dengan latihan.');
await admin.fill('#rl-contents', 'Nasionalisme\nIntegritas\nBela negara\nPilar negara\nBahasa Indonesia');
await admin.fill('#rl-price', '40.000');
await admin.fill('#rl-sale_price', '30.000');
await admin.fill('#rl-pages', '84');
await admin.setInputFiles('#rl-file', { name: 'palsu.pdf', mimeType: 'application/pdf', buffer: Buffer.from('<?php echo 1;') });
await admin.selectOption('#rl-status', 'publish');
await admin.getByRole('button', { name: 'Simpan e-book' }).click();
await admin.getByText('harus berupa PDF atau EPUB').waitFor();
assert.equal(await admin.inputValue('#rl-title'), judul);
lulus('file yang bukan PDF ditolak, isian formulir tidak hilang');
await admin.getByRole('button', { name: 'Simpan e-book' }).click();
await admin.getByText('Disimpan sebagai draf').waitFor();
lulus('tanpa file, e-book tidak bisa terbit');
await admin.setInputFiles('#rl-file', pdf('isi-lengkap.pdf'));
await admin.setInputFiles('#rl-preview', pdf('contoh.pdf'));
await admin.selectOption('#rl-status', 'publish');
await admin.getByRole('button', { name: 'Simpan e-book' }).click();
await admin.locator('.notice-success').waitFor();
await admin.getByText('Sekarang: isi-lengkap.pdf').waitFor();
await potret(admin, 'admin-ebook');
const halamanBuku = await admin.getByRole('link', { name: 'Lihat di situs' }).getAttribute('href');
lulus('e-book terbit');

const kode = `UJI${String(cap).slice(-6)}`;
await admin.goto(wpAdmin('rl-voucher'));
await admin.fill('#rl-code', kode.toLowerCase());
await admin.fill('#rl-value', '20');
await admin.selectOption('#rl-scope', 'ebooks');
await admin.getByRole('button', { name: 'Buat voucher' }).click();
await admin.getByText(`Voucher ${kode} sudah aktif`).waitFor();
await potret(admin, 'admin-voucher');
lulus('voucher dibuat');

const tamu = await buka(390);
await tamu.goto(`${ALAMAT}/`);
await tamu.locator('#ebook').getByText(judul).first().waitFor();
await tamu.goto(`${ALAMAT}/e-book/`);
await muat(tamu);
await potret(tamu, 'hp-toko');
await tamu.getByRole('link', { name: new RegExp(judul) }).click();
await tamu.waitForURL(halamanBuku);
await tamu.getByText('Pilar negara').waitFor();
await muat(tamu);
await potret(tamu, 'hp-ebook');
const contoh = await tamu.getByRole('link', { name: 'Baca contohnya' }).getAttribute('href');
assert.equal((await tamu.request.get(contoh)).status(), 200);
await tamu.getByRole('link', { name: 'Beli e-book' }).click();
await tamu.waitForURL('**/masuk/**');
await tamu.fill('[name="username"]', akun);
await tamu.fill('[name="password"]', 'kalimat sandi coba');
await tamu.locator('form:has([name="password"]) button').last().click();
await tamu.waitForURL(halamanBuku);
lulus('dari toko ke halaman e-book, masuk, lalu kembali ke e-book yang sama');

await tamu.getByRole('link', { name: 'Beli e-book' }).click();
const total = tamu.locator('.is-total dd');
assert.equal(await total.innerText(), 'Rp30.000');
await tamu.fill('#rl-voucher', 'NGAWUR');
await tamu.getByRole('button', { name: 'Pakai' }).click();
await tamu.getByText('Kode voucher tidak ditemukan').waitFor();
await tamu.fill('#rl-voucher', kode);
await tamu.getByRole('button', { name: 'Pakai' }).click();
await tamu.getByText('terpasang, potongan 20%').waitFor();
assert.equal(await total.innerText(), 'Rp24.000');
await muat(tamu);
await potret(tamu, 'hp-beli');
lulus('voucher salah dijelaskan, voucher benar memotong harga');

// Pengalihan ke halaman bayar tidak diikuti; cukup dibaca tujuannya.
const [jawab] = await Promise.all([
  tamu.waitForResponse((r) => r.request().method() === 'POST' && r.status() === 302),
  tamu.getByRole('button', { name: 'Buat pesanan' }).click(),
]);
assert.ok((await jawab.headerValue('location')).includes('/redirection/uji'));
const rak = await tamu.context().newPage();
await rak.goto(`${ALAMAT}/dasbor/`);
await rak.getByRole('link', { name: 'Menunggu pembayaran' }).click();
await rak.getByText(`Voucher ${kode}`).waitFor();
await potret(rak, 'hp-pesanan');
await tamu.goto(`${ALAMAT}/e-book-saya/`);
await tamu.getByText('Rak bukumu masih kosong').waitFor();
await admin.goto(wpAdmin('rl-ebook'));
const id = new URL(await admin.getByRole('row', { name: new RegExp(judul) }).getByRole('link', { name: 'Ubah' }).getAttribute('href'), ALAMAT).searchParams.get('id');
assert.equal((await tamu.request.get(`${ALAMAT}/e-book-saya/?unduh=${id}`)).status(), 403);
lulus('sebelum pembayaran diterima, unduhan ditolak server');

await admin.goto(wpAdmin('rl-pembayaran'));
await admin.getByRole('row', { name: new RegExp(akun) }).getByRole('button', { name: 'Uang sudah masuk' }).click();
await admin.locator('.notice-success').waitFor();
await tamu.goto(`${ALAMAT}/e-book-saya/`);
await muat(tamu);
await potret(tamu, 'hp-rak');
const [unduhan] = await Promise.all([tamu.waitForEvent('download'), tamu.getByRole('link', { name: /^Unduh/ }).click()]);
assert.match(await readFile(await unduhan.path(), 'utf8'), /isi-lengkap/);
assert.match(unduhan.suggestedFilename(), /^peta-belajar-twk.*\.pdf$/);
lulus('setelah diterima, file yang benar terunduh');

const lain = await buka();
await lain.goto(`${ALAMAT}/e-book-saya/?unduh=${id}`);
await lain.waitForURL('**/masuk/**');
lulus('pengunjung yang belum masuk tidak bisa mengunduh');
await lain.goto(halamanBuku);
await potret(lain, 'laptop-ebook');
await lain.goto(`${ALAMAT}/`);
await lain.locator('#ebook').scrollIntoViewIfNeeded();

await admin.goto(wpAdmin('rl-pembayaran'));
await admin.getByLabel('Buka pembelian untuk semua akun').uncheck();
await admin.getByRole('button', { name: 'Simpan', exact: true }).click();
await admin.locator('.notice-success').waitFor();
await lain.goto(halamanBuku);
await lain.getByText('Pembelian belum dibuka').waitFor();
assert.equal(await lain.getByRole('link', { name: 'Beli e-book' }).count(), 0);
lulus('pembelian ditutup, tombol beli hilang');

await browser.close();
assert.deepEqual(galat, []);
console.log('Semua alur toko lulus tanpa galat JavaScript.');
