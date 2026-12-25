// Pengujian bentuk soal di browser: pilihan ganda kompleks, benar/salah per pernyataan, rekaman, dan nilai minus. Jalankan HANYA di situs uji:
//   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-bentuk.mjs
// Soalnya buatan dan tidak bermakna. Jangan memasukkan soal asli ke repositori publik ini.
import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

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

const kolom = 'kode,paket,kategori,topik,indikator,level,tipe,pertanyaan,audio,opsi_a,opsi_b,opsi_c,skor_a,skor_b,skor_c,pembahasan,tahun_acuan,sumber_nama';
const baris = [['kompleks', 'Manakah bilangan genap?', '', 'Dua', 'Tiga', 'Empat'], ['benar_salah', 'Periksa setiap pernyataan.', '', 'Dua lebih besar dari satu.', 'Tiga adalah bilangan genap, walaupun pernyataan ini ditulis cukup panjang supaya turun ke baris berikutnya.', 'Empat habis dibagi dua.'], ['pilihan', 'Dengarkan rekaman, lalu jawab.', 'coba.mp3', 'Benar', 'Keliru', 'Lainnya']]
  .map(([tipe, tanya, audio, a, b, c], i) => `COBA-BTK-${i + 1},coba-bentuk,osn/osn-sma/kimia,Coba,Coba,beginner,${tipe},"${tanya}",${audio},${a},"${b}",${c},4,0,${tipe === 'pilihan' ? 0 : 4},Uraian coba.,2026,Sumber coba`);
const folder = mkdtempSync(join(tmpdir(), 'bentuk-'));
writeFileSync(join(folder, 'soal.csv'), [kolom, ...baris].join('\n'));
// Rekaman MP3 kosong sepanjang setengah detik.
writeFileSync(join(folder, 'coba.mp3'), Buffer.concat(Array(20).fill(Buffer.concat([Buffer.from([0xff, 0xfb, 0x90, 0]), Buffer.alloc(413)]))));
execFileSync('zip', ['-q', 'soal.zip', 'soal.csv', 'coba.mp3'], { cwd: folder });
await admin.goto(wpAdmin('rl-impor'));
await potret(admin, 'bentuk-impor');
await admin.setInputFiles('[name="file"]', join(folder, 'soal.zip'));
await admin.getByRole('button', { name: 'Impor', exact: true }).click();
await admin.getByText('3 soal baru').waitFor();
await admin.goto(wpAdmin('rl-tinjau'));
await potret(admin, 'bentuk-tinjau');
await admin.selectOption('#rl-paket', 'coba-bentuk');
await admin.getByLabel('Saya sudah memeriksa semua').check();
await admin.getByRole('button', { name: 'Verifikasi dan terbitkan paket' }).click();
await admin.getByText('Paket coba-bentuk: 3 soal terbit').waitFor();
for (const [kode, tipe] of [['COBA-BTK-1', 'kompleks'], ['COBA-BTK-2', 'benar_salah'], ['COBA-BTK-3', 'pilihan']]) {
  await admin.goto(wpAdmin('rl-soal', '&paket=coba-bentuk'));
  await admin.getByRole('link', { name: kode }).first().click();
  assert.equal(await admin.inputValue('#rl-type'), tipe);
  assert.ok(await admin.locator('.rl-untuk-pilihan').isVisible() && await admin.locator('.rl-untuk-isian').isHidden());
}
assert.equal(await admin.locator('[data-rl-gambar="audio"] audio').count(), 1);
// Kimia juga ada di ujian lain, jadi kategorinya diambil dari soalnya.
const kimia = await admin.inputValue('#rl-term_id');
await potret(admin, 'bentuk-formulir');
await admin.getByRole('button', { name: 'Simpan perubahan' }).click();
await admin.getByText('Soal disimpan.').waitFor();
assert.ok(await admin.getByText('Terbit', { exact: true }).first().isVisible(), 'menyimpan tanpa mengubah isi tidak menarik soal');
lulus('tiga bentuk soal dan rekaman bisa diimpor, terbit, dan dibuka di formulir');

await admin.goto(wpAdmin('rl-simulasi', '&tampil=tambah'));
await admin.fill('#rl-title', 'Coba Bentuk Paket 8');
const pilihKategori = async (selektor, nama) => admin.selectOption(selektor, { label: await admin.locator(`${selektor} option`).filter({ hasText: new RegExp(`^\\s*${nama}\\s*$`) }).last().textContent() });
await pilihKategori('#rl-term_id', 'OSN-K');
await admin.fill('#rl-duration', '20');
await admin.fill('#rl-packet', 'coba-bentuk');
await admin.selectOption('#rl-subtes-0', kimia);
await admin.locator('[name="sections[0][question_count]"]').fill('3');
await admin.uncheck('[name="shuffle_questions"]');
await admin.uncheck('[name="shuffle_options"]');
await admin.fill('#rl-penalty', '1');
await admin.selectOption('#rl-status', 'published');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('Simulasi disimpan.').waitFor();
assert.equal(await admin.inputValue('#rl-penalty'), '1');

const akun = `bentuk${Date.now()}`;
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

const soal = () => siswa.locator('.rl-ujian-soal:visible');
const pernyataan = (nomor) => soal().getByRole('radiogroup').nth(nomor - 1);
const tersimpan = () => siswa.waitForResponse((r) => r.url().includes('/jawaban') && r.ok());
await siswa.goto(`${ALAMAT}/ruang/osn/osn-sma/`);
await siswa.getByRole('button', { name: /Paket 8/ }).click();
await siswa.waitForURL('**/ujian/**');
await siswa.getByText('Jawaban salah mengurangi nilai 1').waitFor();
await soal().getByRole('checkbox').nth(0).check();
await soal().getByRole('checkbox').nth(2).check();
await tersimpan();
await potret(siswa, 'hp-bentuk-kompleks');
await siswa.getByRole('button', { name: 'Berikutnya' }).click();
await pernyataan(1).getByLabel('Benar').check();
await pernyataan(2).getByLabel('Benar').check();
await tersimpan();
await potret(siswa, 'hp-bentuk-pernyataan');
await siswa.reload();
await siswa.locator('.is-siap').waitFor();
await siswa.getByRole('button', { name: 'Nomor soal' }).click();
await siswa.locator('[data-ke]').nth(0).click();
assert.deepEqual(await soal().locator('.rl-ujian-opsi input').evaluateAll((kotak) => kotak.map((k) => k.checked)), [true, false, true]);
await siswa.getByRole('button', { name: 'Berikutnya' }).click();
assert.ok(await pernyataan(2).getByLabel('Benar').isChecked() && !(await pernyataan(3).getByLabel('Salah').isChecked()));
await siswa.getByRole('button', { name: 'Berikutnya' }).click();
assert.ok(await soal().locator('audio').isVisible());
await potret(siswa, 'hp-bentuk-rekaman');
await siswa.getByRole('button', { name: 'Nomor soal' }).click();
await siswa.getByRole('button', { name: 'Kumpulkan', exact: true }).click();
await siswa.getByText('Masih ada 1 soal yang belum dijawab.').waitFor();
await siswa.getByRole('button', { name: 'Ya, kumpulkan' }).click();
await siswa.waitForURL('**/hasil/**');
assert.match(await siswa.locator('.rl-rapor-nilai').textContent(), /3\s+dari\s+12/);
await siswa.locator('.rl-bahas summary').nth(0).click();
await siswa.locator('.rl-bahas summary').nth(1).click();
await siswa.getByText('Jawabanmu: Benar · Kunci: Salah').waitFor();
await potret(siswa, 'hp-bentuk-hasil');
lulus('simulasi: jawaban bertahan saat dimuat ulang, dan nilainya 4 dikurangi 1');

await siswa.goto(`${ALAMAT}/simulasi/`);
await siswa.getByRole('button', { name: /^Latihan Kimia/ }).click();
await siswa.waitForURL('**/ujian/**');
for (let n = 0; n < 3; n += 1) {
  const periksa = soal().getByRole('button', { name: 'Periksa jawaban' });
  const teks = await soal().textContent();
  assert.ok(await periksa.isDisabled());
  if (teks.includes('bilangan genap?')) {
    await soal().locator('.rl-ujian-opsi label', { hasText: 'Tiga' }).locator('input').check();
    await soal().locator('.rl-ujian-opsi label', { hasText: 'Dua' }).locator('input').check();
  } else if (teks.includes('Periksa setiap')) {
    for (const baris of await soal().getByRole('radiogroup').all()) {
      assert.ok(await periksa.isDisabled(), 'pernyataan belum lengkap');
      await baris.getByLabel((await baris.textContent()).includes('Tiga') ? 'Salah' : 'Benar').check();
    }
  } else {
    await soal().locator('.rl-ujian-opsi label', { hasText: 'Benar' }).locator('input').check();
  }
  await periksa.click();
  await soal().getByText('Uraian coba.').waitFor();
  const judul = await soal().locator('[data-bahas] h3').textContent();
  assert.equal(judul, teks.includes('bilangan genap?') ? 'Belum tepat' : 'Benar');
  await potret(siswa, `hp-bentuk-latihan-${n}`);
  if (n < 2) await siswa.getByRole('button', { name: 'Berikutnya' }).click();
}
lulus('latihan: tombol periksa menunggu jawaban lengkap, lalu kuncinya tampil');

for (const lebar of [320, 768, 1280]) {
  await siswa.setViewportSize({ width: lebar, height: 800 });
  const lebih = await siswa.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  assert.ok(lebih <= 0, `melebar ${lebih}px pada ${lebar}px`);
}

await browser.close();
assert.deepEqual(galat, []);
console.log('Semua bentuk soal lulus tanpa galat JavaScript.');
