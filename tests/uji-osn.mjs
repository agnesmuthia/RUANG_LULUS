// Pengujian OSN di browser: isian singkat, paket setengah gratis, dan halaman materi. Jalankan HANYA di situs uji:
//   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-osn.mjs
// Soalnya buatan dan tidak bermakna. Jangan memasukkan soal asli ke repositori publik ini.
import { chromium } from 'playwright';
import assert from 'node:assert/strict';

const { ALAMAT = 'http://localhost:8099', ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const galat = [];
const browser = await chromium.launch();
const halamanBaru = async () => {
  const page = await (await browser.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  page.setDefaultTimeout(8000);
  page.on('pageerror', (e) => galat.push(`${page.url()}: ${e.message}`));
  return page;
};
const potret = (page, nama, fullPage = true) => (GAMBAR ? page.screenshot({ path: `${GAMBAR}/${nama}.png`, fullPage }) : null);
process.on('uncaughtException', async (e) => {
  console.error(`GAGAL: ${e.message}`);
  for (const [i, page] of browser.contexts().flatMap((k) => k.pages()).entries()) await potret(page, `gagal-${i}`);
  await browser.close();
  process.exit(1);
});
const lulus = (teks) => console.log(`  lulus  ${teks}`);
const masuk = async (page, nama, sandi) => {
  await page.goto(`${ALAMAT}/wp-login.php`);
  await page.fill('#user_login', nama);
  await page.fill('#user_pass', sandi);
  await page.click('#wp-submit');
  await page.waitForURL((url) => !url.pathname.includes('wp-login'));
};
const wpAdmin = (halaman, kueri = '') => `${ALAMAT}/wp-admin/admin.php?page=${halaman}${kueri}`;

const admin = await halamanBaru();
await admin.setViewportSize({ width: 1280, height: 900 });
await masuk(admin, ADMIN, SANDI);

const kolom = 'kode,paket,kategori,topik,indikator,level,tipe,pertanyaan,skor_a,skor_b,kunci_isian,pembahasan,tahun_acuan,sumber_nama,label_asal';
const baris = Array.from({ length: 4 }, (_, i) => `COBA-OSN-${i + 1},coba-osn,osn/osn-sma/informatika,Coba,Coba,beginner,isian,"Tulis angka ${i + 1}.<pre>for (int i = 0; i &lt; n; i++) {\n    jumlah += a[i];\n}</pre>",,,${i + 1}|angka ${i + 1},Uraian coba.,2026,Sumber coba,"Soal coba, nomor ${i + 1}"`);
await admin.goto(wpAdmin('rl-impor'));
await admin.setInputFiles('[name="file"]', { name: 'osn.csv', mimeType: 'text/csv', buffer: Buffer.from([kolom, ...baris].join('\n')) });
await admin.getByRole('button', { name: 'Impor', exact: true }).click();
await admin.getByText('4 soal baru').waitFor();
await admin.goto(wpAdmin('rl-tinjau'));
await potret(admin, 'osn-tinjau');
assert.equal(await admin.inputValue('#rl-paket'), '');
await admin.selectOption('#rl-paket', 'coba-osn');
await admin.getByLabel('Saya sudah memeriksa semua').check();
await admin.getByRole('button', { name: 'Verifikasi dan terbitkan paket' }).click();
await admin.getByText('Paket coba-osn: 4 soal terbit').waitFor();
await admin.goto(wpAdmin('rl-soal', '&paket=coba-osn'));
await admin.getByRole('link', { name: 'COBA-OSN-1' }).first().click();
assert.equal(await admin.inputValue('#rl-answers'), '1 | angka 1');
assert.ok(await admin.locator('.rl-untuk-pilihan').isHidden());
await potret(admin, 'osn-formulir');
lulus('isian singkat bisa diimpor, ditinjau, terbit, dan diedit');

await admin.goto(wpAdmin('rl-simulasi', '&tampil=tambah'));
await admin.fill('#rl-title', 'OSN Coba Paket 9');
const pilihKategori = async (selektor, nama) => admin.selectOption(selektor, { label: await admin.locator(`${selektor} option`).filter({ hasText: new RegExp(`^\\s*${nama}\\s*$`) }).last().textContent() });
await pilihKategori('#rl-term_id', 'OSN-K');
await admin.fill('#rl-duration', '20');
await admin.fill('#rl-packet', 'coba-osn');
await pilihKategori('#rl-subtes-0', 'Informatika');
await admin.locator('[name="sections[0][question_count]"]').fill('4');
// Urutan tetap, supaya soal pertama selalu bisa ditebak.
await admin.uncheck('[name="shuffle_questions"]');
await admin.fill('#rl-free', '4');
await admin.selectOption('#rl-status', 'published');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('Soal gratis harus lebih sedikit').waitFor();
await admin.fill('#rl-free', '2');
await admin.selectOption('#rl-status', 'published');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('Simulasi disimpan.').waitFor();
lulus('separuh soal bisa ditandai gratis');

const akun = `osn${Date.now()}`;
await admin.goto(`${ALAMAT}/wp-admin/user-new.php`);
await admin.fill('#user_login', akun);
await admin.fill('#email', `${akun}@example.com`);
await admin.fill('#pass1', 'kalimat sandi coba');
await admin.uncheck('#send_user_notification');
await admin.selectOption('#role', 'rl_student');
await admin.click('#createusersub');
await admin.waitForURL('**/users.php**');

const siswa = await halamanBaru();
await masuk(siswa, akun, 'kalimat sandi coba');
await siswa.goto(ALAMAT);
await siswa.locator('.rl-menu > summary').click();
await siswa.locator('.rl-menu summary', { hasText: 'OSN' }).click();
await siswa.locator('.rl-menu').getByRole('link', { name: 'OSN SMA' }).click();
await siswa.waitForURL('**/osn-sma/');
assert.ok(await siswa.getByRole('heading', { name: 'Pilih tingkat' }).isVisible());
await potret(siswa, 'hp-osn-sma');
await siswa.getByRole('button', { name: /Paket 9.*Mulai 2 soal gratis/s }).click();
await siswa.waitForURL('**/ujian/**');
const isi = await siswa.content();
assert.ok(isi.includes('Tulis angka 2.') && !isi.includes('Tulis angka 3.') && !isi.includes('angka 1"'));
const soal = () => siswa.locator('.rl-ujian-soal:visible');
await soal().getByLabel('Jawabanmu').fill('Angka 1');
await siswa.waitForResponse((r) => r.url().includes('/jawaban') && r.ok());
await siswa.reload();
await siswa.locator('.is-siap').waitFor();
assert.ok(await siswa.getByText('Masih ada 2 soal lagi di paket ini').isVisible());
await potret(siswa, 'hp-osn-ujian');
await siswa.getByRole('button', { name: 'Sebelumnya' }).click();
assert.equal(await soal().getByLabel('Jawabanmu').inputValue(), 'Angka 1');
await soal().getByText('Soal coba, nomor 1').waitFor();
await siswa.getByRole('button', { name: 'Berikutnya' }).click();
await soal().getByLabel('Jawabanmu').fill('77');
await siswa.getByRole('button', { name: 'Nomor soal' }).click();
await siswa.getByRole('button', { name: 'Kumpulkan', exact: true }).click();
await siswa.getByText('Semua soal sudah dijawab.').waitFor();
await siswa.getByRole('button', { name: 'Ya, kumpulkan' }).click();
await siswa.waitForURL('**/hasil/**');
assert.match(await siswa.locator('.rl-rapor-nilai').textContent(), /1\s+dari\s+2/);
assert.ok(await siswa.getByRole('heading', { name: 'Paket ini masih punya 2 soal lagi' }).isVisible());
await siswa.locator('.rl-bahas summary').last().click();
assert.ok(await siswa.getByText('77', { exact: true }).isVisible());
await potret(siswa, 'hp-osn-hasil');
lulus('siswa gratis mengerjakan separuh pertama, isian tersimpan dan dinilai');

await siswa.goto(`${ALAMAT}/materi/?ujian=osn-sma`);
assert.ok(await siswa.getByRole('heading', { name: 'Materi OSN SMA sedang disiapkan' }).isVisible());
for (const lebar of [320, 390, 768, 1240, 1440]) {
  await siswa.setViewportSize({ width: lebar, height: 800 });
  for (const alamat of ['/', '/materi/', '/ruang/osn/', '/ruang/osn/osn-sma/', '/ruang/osn/osn-sma/informatika/', '/simulasi/']) {
    await siswa.goto(ALAMAT + alamat);
    const lebih = await siswa.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(lebih <= 0, `${alamat} melebar ${lebih}px pada ${lebar}px`);
  }
}
lulus('halaman OSN dan materi tidak melebar');

await browser.close();
assert.deepEqual(galat, []);
console.log('Semua alur OSN lulus tanpa galat JavaScript.');
