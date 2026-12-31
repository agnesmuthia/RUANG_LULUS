/**
 * Halaman langganan dan konfirmasi pembayaran di browser. Rekening dan QRIS-nya tiruan.
 * Membutuhkan simulasi Paket 1 dan Paket 2 yang sudah terbit.
 *
 *   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-bayar.mjs
 */
import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const { ALAMAT = 'http://localhost:8099', ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const browser = await chromium.launch();
const galat = [];
const buka = async (lebar = 1280) => {
  const halaman = await (await browser.newContext({ viewport: { width: lebar, height: 800 }, deviceScaleFactor: 2 })).newPage();
  halaman.on('pageerror', (error) => galat.push(error.message));
  return halaman;
};
const potret = (halaman, nama) => GAMBAR && halaman.screenshot({ path: `${GAMBAR}/bayar-${nama}.png`, fullPage: true });
const lulus = (label) => console.log(`  lulus  ${label}`);
const wpAdmin = (page) => `${ALAMAT}/wp-admin/admin.php?page=${page}`;
const admin = await buka();

await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', ADMIN);
await admin.fill('#user_pass', SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');

const akun = `beli${Date.now()}`;
await admin.goto(`${ALAMAT}/wp-admin/user-new.php`);
await admin.fill('#user_login', akun);
await admin.fill('#email', `${akun}@example.com`);
await admin.fill('#pass1', 'kalimat sandi coba');
if (await admin.locator('.pw-weak').isVisible()) await admin.check('.pw-checkbox');
await admin.selectOption('#role', { label: 'Member' });
await admin.click('#createusersub');
await admin.waitForURL('**/users.php**');
const peran = () => admin.locator('tr', { hasText: `${akun}@example.com` }).locator('td.role').innerText();
assert.equal(await peran(), 'Gratis');
lulus('sebutan akun baru adalah Gratis');

const tamu = await buka();
await tamu.goto(`${ALAMAT}/ruang/asn/cpns/`);
await tamu.locator('.rl-paket-kartu', { hasText: 'Masuk untuk mulai' }).first().waitFor();
assert.equal(await tamu.getByRole('button', { name: /Mulai simulasi/ }).count(), 0);
await tamu.locator('a.rl-paket-kartu[href*="/langganan/"]').first().waitFor();
lulus('Paket 1 penuh hanya untuk yang sudah masuk, dan paket terkunci mengarah ke pilihan paket');

// Pembeli masuk lewat alamat langganan, lalu kembali ke paket yang dipilih.
const pembeli = await buka(390);
await pembeli.goto(`${ALAMAT}/langganan/?paket=pro`);
await pembeli.waitForURL('**/masuk/**');
await pembeli.fill('[name="email"]', akun);
await pembeli.fill('[name="password"]', 'kalimat sandi coba');
await pembeli.locator('form:has([name="password"]) button').last().click();
await pembeli.waitForURL('**/langganan/?paket=pro*');
await pembeli.getByRole('heading', { name: 'Pilih cara belajarmu' }).waitFor();
assert.equal(await pembeli.getByRole('button', { name: 'Buat pesanan' }).count(), 0);
await potret(pembeli, 'hp-tertutup');
await pembeli.goto(`${ALAMAT}/ruang/asn/cpns/`);
await pembeli.locator('a.rl-paket-kartu', { hasText: 'Paket 2' }).first().click();
await pembeli.waitForURL('**/langganan/?paket=premium*');
await pembeli.getByRole('heading', { name: 'Pilih cara belajarmu' }).waitFor();
lulus('akun gratis yang menekan paket terkunci melihat pilihan paket, walau pembelian tertutup');

await admin.goto(wpAdmin('rl-pembayaran'));
await admin.fill('#rl-bank_number', '0000000000');
await admin.fill('#rl-bank_holder', 'Rekening Uji');
const titik = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
await admin.setInputFiles('#rl-qris', { name: 'qris-uji.png', mimeType: 'image/png', buffer: Buffer.from(titik, 'base64') });
await admin.getByLabel('Buka pembelian untuk semua akun').check();
await admin.getByRole('button', { name: 'Simpan', exact: true }).click();
await admin.locator('.notice', { hasText: 'Terbitkan Syarat Layanan' }).waitFor();
assert.equal(await admin.locator('.card .rl-number').innerText(), 'Ditutup');
await admin.goto(`${ALAMAT}/langganan/`);
await admin.getByText('hanya terlihat oleh pengelola').waitFor();
lulus('pembelian menolak dibuka sebelum Syarat Layanan siap, pengelola tetap bisa mencoba');

await admin.goto(`${ALAMAT}/wp-admin/post-new.php?post_type=page`);
await admin.waitForFunction(() => window.wp?.apiFetch);
await admin.evaluate(async () => {
  const [halaman] = await wp.apiFetch({ path: '/wp/v2/pages?slug=syarat-layanan&status=draft,publish' });
  await wp.apiFetch({ path: `/wp/v2/pages/${halaman.id}`, method: 'POST', data: { status: 'publish', content: '<p>Ketentuan uji.</p>' } });
});
await admin.goto(wpAdmin('rl-pembayaran'));
await admin.getByLabel('Buka pembelian untuk semua akun').check();
await admin.getByRole('button', { name: 'Simpan', exact: true }).click();
await admin.locator('.notice-success').waitFor();
await potret(admin, 'admin-pengaturan');
lulus('pembelian dibuka setelah lengkap');

await tamu.goto(`${ALAMAT}/`);
await tamu.getByRole('link', { name: 'Pilih Premium' }).first().waitFor();
await tamu.goto(`${ALAMAT}/ruang/asn/cpns/`);
await potret(tamu, 'cpns-terbuka');

await pembeli.goto(`${ALAMAT}/ruang/asn/cpns/`);
await pembeli.locator('a.rl-paket-kartu', { hasText: 'Paket 2' }).first().click();
await pembeli.waitForURL('**/langganan/?paket=premium*');
assert.equal(await pembeli.locator('#rl-ujian').count(), 0);
await pembeli.getByText('Paket ini untuk CPNS').waitFor();
await pembeli.getByText('12 bulan').first().click();
assert.equal(await pembeli.locator('[data-ujian]').innerText(), 'CPNS');
lulus('dari paket terkunci, ujiannya sudah terisi tanpa pilihan');
await pembeli.goto(`${ALAMAT}/langganan/?paket=premium`);
assert.deepEqual(await pembeli.locator('.rl-pilihan-bayar').first().locator('strong').allInnerTexts(), ['1 bulan', '12 bulan']);
const ujian = pembeli.locator('#rl-ujian');
const ringkasan = pembeli.locator('[data-ujian]');

// Pilihan ujian hanya muncul bila pembeli datang tanpa ujian dan ada lebih dari satu yang dijual.
if (await ujian.count() > 0) {
  assert.equal(await ringkasan.innerText(), 'Belum dipilih');
  await ujian.selectOption({ label: 'CPNS' });
}

assert.equal(await ringkasan.innerText(), 'CPNS');
const total = pembeli.locator('.is-total dd');
assert.equal(await total.innerText(), 'Rp35.000');
await pembeli.getByText('12 bulan').first().click();
assert.equal(await total.innerText(), 'Rp99.000');
assert.equal(await pembeli.locator('[data-durasi]').innerText(), '12 bulan');
await potret(pembeli, 'hp-pilih');
const lebar = await buka();
await lebar.context().addCookies(await pembeli.context().cookies());
await lebar.goto(`${ALAMAT}/langganan/?paket=premium`);
await potret(lebar, 'laptop-pilih');
for (const halaman of [pembeli, lebar]) {
  assert.ok(await halaman.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
}
lulus('pilihan 1 bulan dan 12 bulan, ringkasan mengikuti pilihan');

await pembeli.getByRole('button', { name: 'Buat pesanan' }).click();
await pembeli.waitForURL('**pesanan=RL**');
const jumlah = Number((await pembeli.locator('.rl-pesan-jumlah strong').innerText()).replace(/\D/g, ''));
assert.ok(jumlah > 99_000 && jumlah <= 99_999);
await pembeli.getByText('0000000000').waitFor();
await potret(pembeli, 'hp-bayar');
await lebar.goto(pembeli.url());
await potret(lebar, 'laptop-bayar');
await tamu.goto(pembeli.url());
await tamu.waitForURL('**/masuk/**');
await admin.goto(pembeli.url());
assert.equal(await admin.getByText('0000000000').count(), 0);
lulus('petunjuk bayar dengan kode unik hanya terlihat oleh pembelinya');

await pembeli.fill('[name="payer_name"]', 'Pembeli Uji');
await pembeli.getByRole('button', { name: 'Saya sudah membayar' }).click();
await pembeli.getByRole('heading', { name: 'Pembayaranmu sedang diperiksa' }).waitFor();
await pembeli.goto(`${ALAMAT}/dasbor/`);
await pembeli.getByText('Kamu memakai paket gratis').waitFor();
lulus('menekan sudah membayar tidak mengaktifkan paket');

await admin.goto(wpAdmin('rl-pembayaran'));
const baris = admin.getByRole('row', { name: new RegExp(akun) });
await baris.getByText('Perlu diperiksa').waitFor();
await potret(admin, 'admin-pesanan');
await baris.getByText('Belum ditemukan').click();
await baris.getByRole('textbox').fill('Jumlahnya berbeda');
await baris.getByRole('button', { name: 'Kirim kabar' }).click();
await admin.locator('.notice-success').waitFor();
await pembeli.goto(`${ALAMAT}/dasbor/`);
await pembeli.getByRole('link', { name: 'Pembayaran belum ditemukan' }).click();
await pembeli.getByText('Catatan: Jumlahnya berbeda').waitFor();
await pembeli.getByRole('button', { name: 'Saya sudah membayar' }).click();
await pembeli.getByRole('heading', { name: 'Pembayaranmu sedang diperiksa' }).waitFor();
await admin.goto(wpAdmin('rl-pembayaran'));
await baris.getByRole('button', { name: 'Uang sudah masuk' }).click();
await admin.getByText('Pesanannya sudah dibuka').waitFor();
await baris.getByText('Lunas').waitFor();
await pembeli.goto(`${ALAMAT}/dasbor/`);
await pembeli.getByText('Premium untuk CPNS').waitFor();
await pembeli.goto(`${ALAMAT}/ruang/asn/cpns/`);
await pembeli.locator('button.rl-paket-kartu', { hasText: 'Paket 2' }).first().waitFor();
await admin.goto(`${ALAMAT}/wp-admin/users.php?s=${akun}`);
assert.equal(await peran(), 'Premium');
lulus('setelah diterima pengelola, paket aktif dan sebutan akun menjadi Premium');

await admin.goto(wpAdmin('rl-pembayaran'));
await admin.getByLabel('Buka pembelian untuk semua akun').uncheck();
await admin.getByRole('button', { name: 'Simpan', exact: true }).click();
await admin.locator('.notice-success').waitFor();
await tamu.goto(`${ALAMAT}/`);
assert.equal(await tamu.getByRole('link', { name: 'Pilih Premium' }).count(), 0);
lulus('pembelian bisa ditutup lagi');

await browser.close();
assert.deepEqual(galat, []);
console.log('Semua alur pembayaran lulus tanpa galat JavaScript.');
