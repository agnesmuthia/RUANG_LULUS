// Pengujian alur pengguna di browser sungguhan. Jalankan HANYA di situs uji:
//   ALAMAT=http://ruang-lulus.local EMAIL_LOG=/lokasi/log.jsonl ADMIN=admin SANDI=... node tests/uji-alur.mjs
// EMAIL_LOG berisi satu objek JSON per baris dari setiap email keluar (to, subject, message).
import { chromium } from 'playwright';
import { existsSync, readFileSync } from 'node:fs';
import assert from 'node:assert/strict';

const { ALAMAT = 'http://localhost:8099', EMAIL_LOG, ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const stempel = Date.now();
const sandi = 'kalimat sandi siswa';
const galat = [];

const browser = await chromium.launch();
const halamanBaru = async (opsi = {}) => {
  const konteks = await browser.newContext({ viewport: { width: 390, height: 844 }, ...opsi });
  konteks.setDefaultTimeout(8000);
  const page = await konteks.newPage();
  page.on('pageerror', (e) => galat.push(`${page.url()}: ${e.message}`));
  page.on('console', (m) => {
    // Foto profil Gravatar dimuat dari internet. Gagal memuatnya bukan galat situs ini.
    const luar = m.location().url && !m.location().url.startsWith(ALAMAT);
    if (m.type() === 'error' && !luar) galat.push(`${page.url()}: ${m.text()}`);
  });
  return page;
};
const potret = (page, nama) => (GAMBAR ? page.screenshot({ path: `${GAMBAR}/${nama}.png`, fullPage: true }) : null);
const tautanUntuk = (alamat) => {
  const email = readFileSync(EMAIL_LOG, 'utf8').trim().split('\n').map(JSON.parse).filter((e) => e.to === alamat && e.message.includes('token=')).at(-1);
  // Email bertombol berbentuk HTML, jadi & di alamatnya tertulis sebagai entitas.
  return email.message.match(/https?:[^\s"<]+token=[^\s"<]+/)[0].replaceAll(/&#038;|&amp;/g, '&');
};
const isiLahir = async (page, usia) => {
  await page.getByLabel('Tanggal', { exact: true }).selectOption('1');
  await page.getByLabel('Bulan').selectOption({ label: 'Januari' });
  await page.getByLabel('Tahun').selectOption(String(new Date().getFullYear() - usia));
};
// Bila gagal, simpan gambar semua halaman yang terbuka supaya penyebabnya terlihat.
process.on('uncaughtException', async (e) => {
  console.error(`GAGAL: ${e.message}`);
  for (const [i, page] of browser.contexts().flatMap((k) => k.pages()).entries()) {
    console.error(`  halaman ${i}: ${page.url()}`);
    await potret(page, `gagal-${i}`);
  }
  await browser.close();
  process.exit(1);
});
const lulus = (teks) => console.log(`  lulus  ${teks}`);

const daftar = async (page, { nama, pengguna, usia, wali }) => {
  await page.goto(`${ALAMAT}/daftar/`);
  assert.equal(await page.getByLabel('Email', { exact: true }).count(), 0);
  await page.getByLabel('Nama', { exact: true }).fill(nama);
  await page.getByLabel('Nama pengguna').fill(pengguna);
  await page.getByLabel('Kata sandi').fill(sandi);
  await page.getByRole('button', { name: 'Lihat', exact: true }).click();
  assert.equal(await page.getByLabel('Kata sandi').getAttribute('type'), 'text');
  await page.getByRole('button', { name: 'Sembunyikan' }).click();
  assert.equal(await page.getByLabel('Kata sandi').getAttribute('type'), 'password');
  assert.equal(await page.getByLabel('Email orang tua atau wali').isVisible(), false);
  await isiLahir(page, usia);
  if (wali) {
    await page.getByLabel('Email orang tua atau wali').fill(wali);
    await page.getByLabel('Tujuan belajarmu').selectOption({ label: 'TKA SMP' });
  }
  if (!wali) assert.equal(await page.getByLabel('Email orang tua atau wali').isVisible(), false);
  await page.getByRole('checkbox').check();
  await page.getByRole('button', { name: 'Buat akun gratis' }).click();
  await page.getByRole('heading', { name: wali ? 'Simpan kode ini' : 'Akunmu sudah jadi' }).waitFor();
  return (await page.locator('[data-rl-kode]').textContent()).trim();
};
const masuk = async (page, pengguna, kataSandi) => {
  await page.goto(`${ALAMAT}/masuk/`);
  await page.getByLabel('Nama pengguna').fill(pengguna);
  await page.getByLabel('Kata sandi').fill(kataSandi);
  await page.getByRole('button', { name: 'Masuk' }).click();
};

const admin = await halamanBaru({ viewport: { width: 1280, height: 900 } });
await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', ADMIN);
await admin.fill('#user_pass', SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');
await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=ruang-lulus`);
await potret(admin, 'admin-ringkasan');
const terapkan = admin.getByRole('button', { name: 'Terapkan semua' });
if (await terapkan.count()) {
  await terapkan.click();
  await admin.getByText('Pengaturan dasar sudah diterapkan').waitFor();
}
lulus('admin menerapkan pengaturan dasar');
const calon = await halamanBaru();
await calon.goto(`${ALAMAT}/daftar/`);
assert.ok(await calon.getByText('Pendaftaran belum dibuka').isVisible());
lulus('pendaftaran terkunci sebelum halaman kebijakan terbit');
await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-sumber`);
await admin.locator('tr', { hasText: 'https://www.bkn.go.id/' }).getByRole('button', { name: 'Sudah diperiksa' }).click();
await admin.getByText('Sumber ditandai sudah diperiksa').waitFor();
await potret(admin, 'admin-sumber');
await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-pengaturan`);
await admin.getByLabel('Email bantuan').fill('bantuan@example.com');
await admin.getByLabel('Usia minimal pendaftar').evaluate((el) => { el.min = 1; el.value = 5; });
await admin.getByRole('button', { name: 'Simpan pengaturan' }).click();
assert.equal(await admin.getByLabel('Usia minimal pendaftar').inputValue(), '13');
lulus('pengaturan tersimpan dan usia minimal tidak bisa di bawah 13');
await admin.goto(`${ALAMAT}/wp-admin/edit-tags.php?taxonomy=rl_kategori`);
await potret(admin, 'admin-kategori');
await admin.getByLabel('Name', { exact: true }).or(admin.locator('#tag-name')).first().fill('Kategori Uji');
await admin.locator('#rl-status').selectOption('disembunyikan');
await admin.locator('#submit').click();
await admin.locator('tr', { hasText: 'Kategori Uji' }).getByText('Disembunyikan').waitFor();
lulus('admin menambah kategori lengkap dengan statusnya');

// Menerbitkan kedua halaman kebijakan lewat API WordPress, seperti tombol Terbitkan di editor.
await admin.goto(`${ALAMAT}/wp-admin/post-new.php?post_type=page`);
await admin.waitForFunction(() => window.wp?.apiFetch);
await admin.evaluate(async () => {
  for (const slug of ['kebijakan-privasi', 'syarat-layanan']) {
    const [halaman] = await wp.apiFetch({ path: `/wp/v2/pages?slug=${slug}&status=draft,publish` });
    await wp.apiFetch({ path: `/wp/v2/pages/${halaman.id}`, method: 'POST', data: { status: 'publish' } });
  }
});

const rusak = await admin.evaluate(async () => {
  const semua = await wp.apiFetch({ path: '/wp/v2/pages?per_page=50&context=edit' });
  const periksa = (blok) => blok.flatMap((b) => [...(b.isValid ? [] : [b.name]), ...periksa(b.innerBlocks)]);
  return semua.flatMap((h) => periksa(wp.blocks.parse(h.content.raw)).map((nama) => `${h.slug}: ${nama}`));
});
assert.deepEqual(rusak, []);
lulus('semua halaman bawaan bisa diedit di editor WordPress');

const siswa = await halamanBaru();
const penggunaDewasa = `dewasa${stempel}`;
await siswa.goto(`${ALAMAT}/daftar/`);
await potret(siswa, 'daftar');
const kode = await daftar(siswa, { nama: "Rani D'Angelo <b>", pengguna: penggunaDewasa, usia: 25 });
await potret(siswa, 'kode-pemulihan');
await siswa.getByRole('link', { name: 'Sudah saya simpan, mulai belajar' }).click();
await siswa.waitForURL('**/dasbor/');
assert.ok(await siswa.getByRole('heading', { name: "Halo, Rani D'Angelo" }).isVisible());
lulus('siswa dewasa mendaftar tanpa email dan langsung masuk dasbor');
const pulih = await halamanBaru();
await pulih.goto(`${ALAMAT}/masuk/`);
await pulih.getByRole('link', { name: 'Lupa kata sandi?' }).click();
await pulih.getByLabel('Nama pengguna', { exact: true }).fill(penggunaDewasa);
await pulih.getByLabel('Kode pemulihan').fill('AAAAAA');
await pulih.getByLabel('Kata sandi baru').fill(`${sandi} baru`);
await pulih.getByRole('button', { name: 'Ganti kata sandi' }).click();
await pulih.getByText('Nama pengguna atau kode pemulihan salah').waitFor();
await potret(pulih, 'lupa-sandi');
await pulih.getByLabel('Kode pemulihan').fill(kode.toLowerCase());
await pulih.getByLabel('Kata sandi baru').fill(`${sandi} baru`);
await pulih.getByRole('button', { name: 'Ganti kata sandi' }).click();
await pulih.getByRole('heading', { name: 'Kata sandi sudah diganti' }).waitFor();
assert.notEqual((await pulih.locator('[data-rl-kode]').textContent()).trim(), kode);
await masuk(pulih, penggunaDewasa, `${sandi} baru`);
await pulih.waitForURL('**/dasbor/');
lulus('lupa kata sandi diganti memakai kode pemulihan, lalu kodenya berganti');
await masuk(await halamanBaru(), penggunaDewasa, sandi);
await siswa.goto(`${ALAMAT}/profil/`);
if (/\/masuk\//.test(siswa.url())) {
  await siswa.getByLabel('Nama pengguna').fill(penggunaDewasa);
  await siswa.getByLabel('Kata sandi').fill(`${sandi} baru`);
  await siswa.getByRole('button', { name: 'Masuk' }).click();
  await siswa.waitForURL('**/profil/');
}
await siswa.goto(`${ALAMAT}/dasbor/`);
await potret(siswa, 'dasbor-kosong');
await siswa.getByRole('checkbox', { name: 'CPNS' }).check({ force: true });
await siswa.getByRole('checkbox', { name: 'LPDP' }).check({ force: true });
await siswa.getByRole('checkbox', { name: 'TOEFL iBT' }).check({ force: true });
assert.ok(await siswa.getByRole('checkbox', { name: 'PPPK' }).isDisabled());
await siswa.getByRole('button', { name: 'Simpan pilihan' }).click();
await siswa.getByRole('heading', { name: 'Rekomendasi untukmu' }).waitFor();
await potret(siswa, 'dasbor');
lulus('target ujian tersimpan, maksimal tiga');
await siswa.goto(`${ALAMAT}/wp-admin/`);
assert.match(siswa.url(), /\/dasbor\/$/);
const ditolak = await siswa.request.get(`${ALAMAT}/wp-admin/admin.php?page=rl-anggota`);
assert.ok(ditolak.status() === 403 && ! (await ditolak.text()).includes(penggunaDewasa));
lulus('siswa tidak bisa membuka wp-admin');
await siswa.goto(`${ALAMAT}/profil/`);
await potret(siswa, 'profil');
await siswa.locator('#rl-current_password').fill(`${sandi} baru`);
await siswa.getByRole('button', { name: 'Buat kode pemulihan baru' }).click();
await siswa.getByRole('heading', { name: 'Ini kode pemulihan barumu' }).waitFor();
await siswa.getByRole('link', { name: 'Sudah saya simpan' }).click();
lulus('kode pemulihan baru bisa dibuat dari profil');
const gmail = `gmail${stempel}@example.com`;
await siswa.goto(`${ALAMAT}/profil/`);
await siswa.getByLabel('Gmail atau email lain').fill(gmail);
await siswa.locator('#rl-email_password').fill(`${sandi} baru`);
await siswa.getByRole('button', { name: 'Kirim tautan konfirmasi' }).click();
await siswa.getByRole('heading', { name: 'Cek emailmu' }).waitFor();
await siswa.goto(tautanUntuk(gmail));
await siswa.locator('#rl-password').fill(`${sandi} baru`);
await siswa.getByRole('button', { name: 'Simpan email' }).click();
await siswa.getByRole('heading', { name: 'Email tersimpan' }).waitFor();
const lupa = await halamanBaru();
await lupa.goto(`${ALAMAT}/masuk/?lupa=1`);
await lupa.getByLabel('Username atau Gmail').fill(penggunaDewasa);
await lupa.getByRole('button', { name: 'Kirim tautan ke Gmail' }).click();
await lupa.getByRole('heading', { name: 'Cek emailmu' }).waitFor();
const tautanSandi = readFileSync(EMAIL_LOG, 'utf8').trim().split('\n').map(JSON.parse).filter((e) => e.to === gmail).at(-1).message.match(/https?:\S+action=rp\S+/)[0];
await lupa.goto(tautanSandi);
// Halaman bawaan WordPress lebih dulu mengisi kata sandi acak lewat skripnya. Tunggu, baru ganti.
await lupa.waitForFunction(() => document.querySelector('#pass1')?.value.length > 0);
await lupa.locator('#pass1').fill(`${sandi} lewat gmail`);
await lupa.locator('#wp-submit').click();
await lupa.waitForURL(/action=(resetpass|rp)/);
await lupa.locator('#resetpassform').waitFor({ state: 'detached' });
await masuk(lupa, penggunaDewasa, `${sandi} lewat gmail`);
await lupa.waitForURL('**/dasbor/');
lulus('Gmail opsional dikonfirmasi, lalu kata sandi diganti lewat tautan di Gmail');
await masuk(siswa, penggunaDewasa, `${sandi} lewat gmail`);
await siswa.waitForURL('**/dasbor/');
await siswa.goto(`${ALAMAT}/profil/`);
await siswa.getByLabel('Nama', { exact: true }).fill('A');
await siswa.getByRole('button', { name: 'Simpan perubahan' }).click();
await siswa.getByText('Isi nama 2 sampai 60 huruf').waitFor();
await siswa.getByLabel('Nama', { exact: true }).fill('Sari');
await siswa.getByLabel('Target soal per hari').selectOption('20');
await siswa.getByRole('button', { name: 'Simpan perubahan' }).click();
await siswa.getByText('Perubahan tersimpan').waitFor();
await siswa.goto(`${ALAMAT}/dasbor/`);
assert.ok(await siswa.getByText('0/20').isVisible());
lulus('profil dan target harian tersimpan');

const lama = await halamanBaru();
await lama.goto(`${ALAMAT}/daftar/`);
await isiLahir(lama, 15);
await lama.getByLabel('Email orang tua atau wali').waitFor();
await potret(lama, 'daftar-anak');
await lama.getByLabel('Tahun').selectOption('1996');
assert.equal(await lama.getByLabel('Email orang tua atau wali').isVisible(), false);
await potret(lama, 'daftar-dewasa');
lulus('tahun 1996 langsung dipilih, email wali hanya muncul untuk usia di bawah 18');

const tanpaJs = await halamanBaru({ javaScriptEnabled: false });
const penggunaTanpaJs = `tanpajs${stempel}`;
await tanpaJs.goto(`${ALAMAT}/daftar/`);
await tanpaJs.getByLabel('Nama', { exact: true }).fill('Rani');
await tanpaJs.getByLabel('Nama pengguna').fill(penggunaTanpaJs);
await tanpaJs.getByLabel('Kata sandi').fill(sandi);
await isiLahir(tanpaJs, 15);
await tanpaJs.getByRole('checkbox').check();
await tanpaJs.getByRole('button', { name: 'Buat akun gratis' }).click();
await tanpaJs.getByText('Isi email orang tua atau wali karena').waitFor();
assert.equal(await tanpaJs.getByLabel('Tahun').inputValue(), String(new Date().getFullYear() - 15));
assert.equal(existsSync(EMAIL_LOG) && readFileSync(EMAIL_LOG, 'utf8').includes(penggunaTanpaJs), false);
lulus('tanpa JavaScript, server tetap meminta email wali dan isian tidak hilang');

const anak = await halamanBaru();
const penggunaAnak = `anak${stempel}`;
const emailWali = `wali${stempel}@example.com`;
await daftar(anak, { nama: 'Bima', pengguna: penggunaAnak, usia: 15, wali: emailWali });
await masuk(anak, penggunaAnak, sandi);
assert.ok(await anak.getByText('menunggu persetujuan orang tua').isVisible());
await potret(anak, 'masuk-menunggu');
const wali = await halamanBaru();
await wali.goto(tautanUntuk(emailWali));
await potret(wali, 'wali');
await wali.getByText('persiapan TKA SMP').waitFor();
await wali.getByRole('button', { name: 'VERIFIKASI' }).click();
await wali.getByText('persetujuan Anda tersimpan').waitFor();
await masuk(anak, penggunaAnak, sandi);
await anak.waitForURL('**/dasbor/');
lulus('siswa di bawah umur baru bisa masuk setelah wali setuju');
await wali.goto(tautanUntuk(emailWali));
await wali.getByText('Akun ini sudah disetujui').waitFor();
assert.equal(await wali.getByRole('button', { name: 'VERIFIKASI' }).count(), 0);
lulus('tautan wali yang dibuka lagi hanya memberi tahu sudah disetujui');

await anak.goto(`${ALAMAT}/profil/`);
await anak.getByText('Hapus akun', { exact: true }).click();
await anak.getByLabel('Ketik kata sandi').fill('salah sekali');
await anak.getByRole('button', { name: 'Hapus akun saya' }).click();
await anak.getByText('akun tidak dihapus').waitFor();
await anak.getByLabel('Ketik kata sandi').fill(sandi);
await anak.getByRole('button', { name: 'Hapus akun saya' }).click();
await anak.getByText('Akunmu sudah dihapus').waitFor();
lulus('siswa bisa menghapus akunnya sendiri');

const tamu = await halamanBaru();
assert.equal((await tamu.request.get(`${ALAMAT}/ruang/kategori-uji/`)).status(), 404);
lulus('kategori tersembunyi tidak bisa dibuka pengunjung');
await tamu.goto(`${ALAMAT}/dasbor/`);
assert.match(tamu.url(), /\/masuk\//);
await tamu.goto(ALAMAT);
await tamu.getByLabel('Mau persiapan ujian apa?').fill('tiu');
await tamu.locator('.rl-hasil a').first().click();
await tamu.waitForURL('**/ruang/asn/cpns/tiu/');
assert.equal(await tamu.locator('meta[name=robots]').getAttribute('content'), 'noindex, follow');
assert.ok(await tamu.getByRole('link', { name: 'BKN', exact: true }).isVisible());
assert.equal(await tamu.getByRole('link', { name: 'SSCASN BKN' }).count(), 0);
lulus('pencarian, noindex, dan sumber yang sudah diperiksa');
await tamu.goto(ALAMAT);
await tamu.getByRole('button', { name: 'LPDP' }).click();
await tamu.getByRole('heading', { name: /Hasil untuk/ }).waitFor();
lulus('tombol pintasan membuka hasil pencarian');
await tamu.goto(ALAMAT);
await tamu.getByRole('button', { name: '39', exact: true }).click();
assert.ok(await tamu.getByText('Benar, pintunya terbuka').isVisible());
lulus('contoh soal di beranda berfungsi');

for (const [lebar, tinggi] of [[360, 740], [768, 1024], [1280, 800], [1600, 900]]) {
  await tamu.setViewportSize({ width: lebar, height: tinggi });
  for (const alamat of ['/', '/ruang/', '/ruang/asn/', '/ruang/polri-tni/akpol/', '/daftar/', '/tentang/', '/kebijakan-privasi/', '/tidak-ada/']) {
    await tamu.goto(ALAMAT + alamat);
    const lebih = await tamu.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(lebih <= 0, `${alamat} melebar ${lebih}px pada ${lebar}px`);
    if (lebar === 360 || lebar === 1280) await potret(tamu, `${lebar}${alamat.replaceAll('/', '_')}`);
  }
}
lulus('tidak ada halaman yang melebar pada HP, tablet, laptop, dan desktop');

await browser.close();
// Halaman 404 sengaja dibuka, jadi pesan browser untuk alamat itu bukan galat situs.
const nyata = galat.filter((g) => !g.includes('/tidak-ada/'));
assert.deepEqual(nyata, []);
console.log('Semua alur lulus tanpa galat JavaScript.');
