// Pengujian bank soal, simulasi, dan latihan di browser. Jalankan HANYA di situs uji yang bank soalnya masih kosong:
//   ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-ujian.mjs
// Soalnya buatan dan tidak bermakna. Jangan memasukkan soal asli ke repositori publik ini.
import { chromium } from 'playwright';
import { crc32 } from 'node:zlib';
import assert from 'node:assert/strict';

const { ALAMAT = 'http://localhost:8099', ADMIN = 'admin', SANDI, GAMBAR } = process.env;
const galat = [];
const browser = await chromium.launch();
const halamanBaru = async (opsi = {}) => {
  const konteks = await browser.newContext({ viewport: { width: 390, height: 844 }, ...opsi });
  konteks.setDefaultTimeout(8000);
  const page = await konteks.newPage();
  page.on('pageerror', (e) => galat.push(`${page.url()}: ${e.message}`));
  page.on('console', (m) => {
    const luar = m.location().url && !m.location().url.startsWith(ALAMAT);
    if (m.type() === 'error' && !luar && !m.text().includes('ERR_INTERNET_DISCONNECTED')) galat.push(`${page.url()}: ${m.text()}`);
  });
  return page;
};
const potret = (page, nama, fullPage = true) => (GAMBAR ? page.screenshot({ path: `${GAMBAR}/${nama}.png`, fullPage }) : null);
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
const masuk = async (page, nama, sandi) => {
  await page.goto(`${ALAMAT}/wp-login.php`);
  await page.fill('#user_login', nama);
  await page.fill('#user_pass', sandi);
  await page.click('#wp-submit');
  await page.waitForURL((url) => !url.pathname.includes('wp-login'));
};
const wpAdmin = (halaman, kueri = '') => `${ALAMAT}/wp-admin/admin.php?page=${halaman}${kueri}`;

/** ZIP tanpa kompresi, cukup untuk membawa CSV dan gambar uji. */
const buatZip = (isi) => {
  const badan = [];
  const daftar = [];
  let posisi = 0;
  for (const [nama, teks] of Object.entries(isi)) {
    const [n, d] = [Buffer.from(nama), Buffer.from(teks)];
    const umum = Buffer.alloc(26);
    umum.writeUInt16LE(20, 0);
    umum.writeUInt16LE(0x21, 8);
    umum.writeUInt32LE(crc32(d), 10);
    umum.writeUInt32LE(d.length, 14);
    umum.writeUInt32LE(d.length, 18);
    umum.writeUInt16LE(n.length, 22);
    badan.push(Buffer.from('PK\x03\x04'), umum, n, d);
    const ekor = Buffer.alloc(14);
    ekor.writeUInt32LE(posisi, 10);
    daftar.push(Buffer.from('PK\x01\x02'), Buffer.from([20, 0]), umum, ekor, n);
    posisi += 30 + n.length + d.length;
  }
  const pusat = Buffer.concat(daftar);
  const akhir = Buffer.alloc(22);
  akhir.write('PK\x05\x06', 'latin1');
  akhir.writeUInt16LE(Object.keys(isi).length, 8);
  akhir.writeUInt16LE(Object.keys(isi).length, 10);
  akhir.writeUInt32LE(pusat.length, 12);
  akhir.writeUInt32LE(posisi, 16);
  return Buffer.concat([...badan, pusat, akhir]);
};
const kolom = 'kode,kategori,topik,indikator,level,pertanyaan,gambar,opsi_a,opsi_b,opsi_c,skor_a,skor_b,skor_c,pembahasan,tahun_acuan,sumber_nama,sumber_url,status';
const baris = [
  ...Array.from({ length: 12 }, (_, i) => `COBA-TWK-${i + 1},asn/cpns/twk/pancasila,Materi coba,Indikator coba,beginner,"Pertanyaan coba <strong>nomor ${i + 1}</strong>. Pilih yang bertuliskan tepat.",${i === 0 ? 'coba.svg' : ''},Keliru satu,Tepat,Keliru dua,0,5,0,Uraian coba.,2026,Sumber coba,https://example.com/,published`),
  ...Array.from({ length: 4 }, (_, i) => `COBA-TKP-${i + 1},asn/cpns/tkp,Situasi coba,Indikator coba,beginner,Situasi coba nomor ${i + 1}.,,Skor satu,Skor lima,Skor tiga,1,5,3,Uraian coba.,2026,Sumber coba,https://example.com/,in_review`),
];
const zip = buatZip({
  'soal.csv': [kolom, ...baris].join('\n'),
  'gambar/coba.svg': '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 80"><rect width="200" height="80" fill="#EFECFF"/><circle cx="100" cy="40" r="24" fill="#6B4EF0"/></svg>',
});

const admin = await halamanBaru({ viewport: { width: 1280, height: 900 } });
await masuk(admin, ADMIN, SANDI);
await admin.goto(wpAdmin('rl-impor'));
await admin.setInputFiles('#rl-file', { name: 'soal.zip', mimeType: 'application/zip', buffer: zip });
await admin.getByRole('button', { name: 'Impor', exact: true }).click();
await admin.getByText('Impor selesai: 16 soal baru').waitFor();
await potret(admin, 'admin-impor');
lulus('impor ZIP bergambar dari wp-admin');

await admin.goto(wpAdmin('rl-tinjau'));
await potret(admin, 'admin-tinjau');
for (let i = 0; i < 16; i += 1) await admin.getByRole('button', { name: 'Benar, verifikasi' }).click();
await admin.getByText('Tidak ada soal yang menunggu tinjauan').waitFor();
lulus('antrean tinjauan berjalan sampai habis');

await admin.goto(wpAdmin('rl-soal'));
await potret(admin, 'admin-soal');
await admin.locator('#cb-select-all-1').check();
await admin.selectOption('#bulk-action-selector-top', 'published');
await admin.click('#doaction');
await admin.getByText('16 soal dipindahkan ke Terbit').waitFor();
const unduhan = admin.waitForEvent('download');
await admin.getByRole('button', { name: 'Ekspor CSV' }).click();
assert.match((await unduhan).suggestedFilename(), /^bank-soal-.*\.csv$/);
lulus('terbit massal dan ekspor');

await admin.goto(wpAdmin('rl-soal', '&tampil=tambah'));
await admin.fill('#rl-code', 'COBA-DRAF');
await admin.selectOption('#rl-term_id', { label: await admin.locator('#rl-term_id option', { hasText: 'TIU' }).first().textContent() });
await admin.fill('#rl-body', 'Soal draf');
await admin.getByRole('button', { name: 'Simpan sebagai draf' }).click();
await admin.getByText('Belum ada kunci jawaban').waitFor();
assert.equal(await admin.inputValue('#rl-body'), 'Soal draf');
await admin.getByLabel('Isi pilihan A').fill('Ya');
await admin.getByLabel('Isi pilihan B').fill('Tidak');
await admin.locator('[name="options[0][weight]"]').fill('5');
await admin.getByRole('button', { name: 'Simpan sebagai draf' }).click();
await admin.getByText('Soal disimpan.').waitFor();
await potret(admin, 'admin-form');
lulus('formulir soal menolak isian kurang dan tidak menghilangkan ketikan');

await admin.goto(wpAdmin('rl-simulasi', '&tampil=tambah'));
await admin.fill('#rl-title', 'Simulasi coba');
const pilihKategori = async (selektor, nama) => admin.selectOption(selektor, { label: await admin.locator(`${selektor} option`).filter({ hasText: new RegExp(`^\\s*${nama}\\s*$`) }).first().textContent() });
await pilihKategori('#rl-term_id', 'CPNS');
await admin.fill('#rl-duration', '20');
await pilihKategori('#rl-subtes-0', 'TWK');
await admin.locator('[name="sections[0][question_count]"]').fill('6');
await admin.locator('[name="sections[0][passing_score]"]').fill('15');
await pilihKategori('#rl-subtes-1', 'TKP');
await admin.locator('[name="sections[1][question_count]"]').fill('9');
await admin.selectOption('#rl-status', 'published');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('butuh 9, tersedia 4').waitFor();
await admin.locator('[name="sections[1][question_count]"]').fill('2');
await admin.selectOption('#rl-status', 'published');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('Simulasi disimpan.').waitFor();
await potret(admin, 'admin-simulasi');
await admin.selectOption('#rl-status', 'draft');
await admin.getByRole('button', { name: 'Simpan simulasi' }).click();
await admin.getByText('Simulasi disimpan.').waitFor();
await admin.goto(wpAdmin('rl-simulasi'));
assert.equal(await admin.getByRole('button', { name: 'Terbitkan' }).count(), 1);
await admin.getByRole('button', { name: 'Terbitkan' }).click();
await admin.getByText('Simulasi coba sudah terbit').waitFor();
assert.equal(await admin.getByRole('button', { name: 'Terbitkan' }).count(), 0);
await potret(admin, 'admin-daftar-simulasi');
lulus('simulasi hanya bisa terbit bila soalnya cukup, juga lewat tombol di daftar');

const akun = `coba${Date.now()}`;
await admin.goto(`${ALAMAT}/wp-admin/user-new.php`);
await admin.fill('#user_login', akun);
await admin.fill('#email', `${akun}@example.com`);
await admin.fill('#pass1', 'kalimat sandi coba');
await admin.uncheck('#send_user_notification');
await admin.selectOption('#role', 'rl_student');
await admin.click('#createusersub');
await admin.waitForURL('**/users.php**');

const siswa = await halamanBaru();
await siswa.goto(`${ALAMAT}/ruang/asn/cpns/`);
assert.equal(await siswa.getByText('Paket bertanda Draf').count(), 0);
await siswa.getByRole('link', { name: /Masuk untuk mulai/ }).click();
await siswa.fill('#rl-email', `${akun}@example.com`);
await siswa.fill('#rl-password', 'kalimat sandi coba');
await siswa.getByRole('button', { name: 'Masuk' }).click();
await siswa.waitForURL('**/ruang/asn/cpns/#paket');
assert.ok(await siswa.getByRole('heading', { name: 'Gratis', exact: true }).isVisible());
assert.equal(await siswa.getByRole('heading', { name: 'Yang akan kamu pelajari' }).count(), 0);
await potret(siswa, 'hp-cpns');
lulus('halaman CPNS langsung menampilkan paket, dan masuk kembali ke halaman yang sama');
await siswa.getByRole('button', { name: 'Mulai simulasi' }).click();
await siswa.waitForURL('**/ujian/**');
const alamatUjian = siswa.url();
const html = await (await siswa.request.get(alamatUjian)).text();
assert.match(html, /data-soal=/);
assert.ok(!/Uraian coba|data-hasil|"skor"|terbaik/.test(html), 'kunci atau pembahasan ikut tercetak');
lulus('halaman ujian tidak membocorkan kunci, skor, atau pembahasan');

const soal = () => siswa.locator('.rl-ujian-soal:visible');
// Kotak pilihan menutupi seluruh labelnya, jadi yang diklik adalah labelnya.
const pilih = (teks) => soal().locator('label', { hasText: new RegExp(`${teks}\\s*$`) }).click();
const tersimpan = () => siswa.waitForResponse((r) => r.url().includes('/jawaban') && r.ok());
await potret(siswa, 'hp-ujian', false);
assert.match(await soal().locator('.rl-materi-soal').innerText(), /^TWK/);
let simpan = tersimpan();
await pilih('Tepat');
await pilih('Masih ragu-ragu');
await simpan;
await siswa.reload();
await siswa.locator('.is-siap').waitFor();
assert.match(await siswa.locator('[data-ke]').first().getAttribute('aria-label'), /dijawab, ragu-ragu/);
lulus('jawaban dan tanda ragu-ragu bertahan setelah halaman dimuat ulang');

await siswa.context().setOffline(true);
const idSoal = await soal().getAttribute('data-soal');
await pilih('Tepat');
await siswa.getByText('aman di perangkat ini').waitFor();
simpan = tersimpan();
await siswa.context().setOffline(false);
await simpan;
await siswa.reload();
assert.equal(await siswa.locator(`[data-soal="${idSoal}"] input:checked`).count(), 1);
lulus('jawaban saat internet putus terkirim setelah tersambung');

await siswa.getByRole('button', { name: 'Nomor soal' }).click();
await potret(siswa, 'hp-nomor', false);
await siswa.locator('[data-ke]').last().click();
assert.match(await siswa.locator('[data-subtes]').textContent(), /TKP/);
simpan = tersimpan();
await pilih('Skor tiga');
await simpan;
await siswa.setViewportSize({ width: 1280, height: 800 });
await potret(siswa, 'desktop-ujian', false);
await siswa.getByRole('button', { name: 'Kumpulkan', exact: true }).click();
await siswa.getByText('Masih ada 5 soal yang belum dijawab. 1 soal ditandai ragu-ragu.').waitFor();
await potret(siswa, 'desktop-kumpulkan', false);
await siswa.getByRole('button', { name: 'Ya, kumpulkan' }).click();
await siswa.waitForURL('**/hasil/**');
assert.match(await siswa.locator('.rl-rapor-nilai').textContent(), /13\s+dari\s+40/);
assert.ok(await siswa.getByText('Kurang 5 dari ambang 15').isVisible());
await siswa.locator('.rl-bahas summary').first().click();
await potret(siswa, 'desktop-hasil');
await siswa.setViewportSize({ width: 390, height: 844 });
await potret(siswa, 'hp-hasil');
await siswa.locator('.rl-saring label', { hasText: 'Kosong 5' }).click();
assert.equal(await siswa.locator('.rl-bahas:visible').count(), 5);
const laporan = await siswa.locator('.rl-bahas:visible .rl-bahas-lapor a').first().getAttribute('href');
await siswa.goto(alamatUjian);
assert.match(siswa.url(), /\/hasil\//);
await siswa.goto(laporan);
assert.ok(await siswa.locator('input[value="koreksi"]').isChecked());
const awalan = await siswa.inputValue('#rl-message');
assert.match(awalan, /^Soal [\w-]+: $/);
await siswa.fill('#rl-reply_email', '');
await siswa.getByRole('button', { name: 'Kirim pesan' }).click();
await siswa.getByText('Tulis sedikit lebih jelas').waitFor();
await siswa.fill('#rl-message', `${awalan}Kuncinya tidak cocok dengan pembahasan`);
await potret(siswa, 'hp-lapor');
await siswa.getByRole('button', { name: 'Kirim pesan' }).click();
await siswa.getByText('Pesanmu sudah kami terima').waitFor();
await admin.goto(wpAdmin('rl-pesan'));
await admin.getByRole('link', { name: 'Buka soal ini' }).click();
// Soal diacak, dan pencarian COBA-TWK-1 juga menemukan nomor 10 sampai 12.
assert.ok(await admin.locator('.wp-list-table tbody tr').count() >= 1);
await admin.getByText(awalan.slice(5, -2)).first().waitFor();
lulus('soal keliru bisa dilaporkan dan dibuka admin');
lulus('nilai, ambang, pembahasan, dan saringan hasil');

await siswa.goto(`${ALAMAT}/simulasi/`);
assert.ok(await siswa.getByText('Jatah simulasi gratis tujuh hari ini sudah terpakai').first().isVisible());
await siswa.getByRole('button', { name: 'Latihan TWK CPNS' }).click();
await siswa.waitForURL('**/ujian/**');
await pilih('Keliru satu');
await soal().getByRole('button', { name: 'Periksa jawaban' }).click();
await siswa.getByRole('heading', { name: 'Belum tepat' }).waitFor();
assert.ok(await soal().getByText('Uraian coba.').isVisible());
assert.match(await soal().getByRole('link', { name: 'Laporkan soal ini' }).getAttribute('href'), /soal=/);
await potret(siswa, 'hp-latihan', false);
await siswa.reload();
await siswa.locator('[data-ke]').first().evaluate((a) => a.click());
assert.ok(await siswa.getByRole('heading', { name: 'Belum tepat' }).isVisible());
lulus('latihan: jawaban terkunci dan pembahasan langsung tampil');
await siswa.getByRole('button', { name: 'Nomor soal' }).click();
await siswa.getByRole('button', { name: 'Selesai dan lihat hasil' }).click();
await siswa.getByRole('button', { name: 'Ya, kumpulkan' }).click();
await siswa.waitForURL('**/hasil/**');
await siswa.goto(`${ALAMAT}/hasil/`);
assert.equal(await siswa.locator('.rl-riwayat li').count(), 2);
await siswa.goto(`${ALAMAT}/dasbor/`);
assert.ok(await siswa.getByRole('link', { name: 'Simulasi coba' }).isVisible());
await potret(siswa, 'hp-dasbor');
lulus('riwayat dan dasbor');
await siswa.getByRole('checkbox', { name: 'CPNS', exact: true }).check({ force: true });
await siswa.getByRole('button', { name: 'Simpan pilihan' }).click();
await siswa.waitForURL('**/ruang/asn/cpns/');
await siswa.goto(`${ALAMAT}/dasbor/`);
await siswa.locator('.rl-daftar-ujian a', { hasText: 'CPNS' }).click();
await siswa.waitForURL('**/ruang/asn/cpns/');
lulus('memilih CPNS di dasbor langsung membuka halaman CPNS');

// Waktu habis: server memendekkan tenggat lewat jam browser yang dimajukan.
await admin.goto(wpAdmin('rl-simulasi'));
await admin.getByRole('row', { name: /Simulasi coba/ }).getByRole('button', { name: 'Kerjakan' }).click();
await admin.waitForURL('**/ujian/**');
await admin.clock.install();
await admin.reload();
await admin.locator('.is-siap').waitFor();
await admin.clock.fastForward('20:05');
await admin.waitForURL('**/hasil/**');
lulus('jawaban dikumpulkan otomatis saat waktu habis');

await admin.goto(wpAdmin('rl-anggota'));
await admin.getByRole('row', { name: new RegExp(akun) }).getByRole('link', { name: 'Atur akses' }).click();
await admin.getByRole('button', { name: 'Beri akses' }).click();
await admin.getByText('Akses Premium diberikan untuk 30 hari').waitFor();
await potret(admin, 'admin-akses');
await siswa.goto(`${ALAMAT}/simulasi/`);
assert.ok(await siswa.getByRole('button', { name: 'Mulai simulasi' }).isVisible());
await siswa.goto(`${ALAMAT}/dasbor/`);
await siswa.getByText('Premium untuk semua ujian').waitFor();
assert.match(await siswa.locator('#paketmu').textContent(), /Aktif sampai \d+ \w+ \d{4}/);
await potret(siswa, 'dasbor-premium');
await admin.goto(wpAdmin('ruang-lulus'));
await potret(admin, 'admin-ringkasan-pelanggan');
await admin.locator('#pelanggan').getByRole('link', { name: /Premium/ }).click();
assert.match(await admin.getByRole('row', { name: new RegExp(akun) }).textContent(), /Premium semua ujian\s*sampai \d+ \w+ \d{4}, 30 hari lagi/);
await potret(admin, 'admin-siswa-premium');
await admin.getByRole('link', { name: /^Sudah habis/ }).click();
assert.equal(await admin.getByRole('row', { name: new RegExp(akun) }).count(), 0);
lulus('admin memantau jumlah pelanggan dan masa aktif paket');
await admin.goto(wpAdmin('rl-anggota'));
await admin.getByRole('row', { name: new RegExp(akun) }).getByRole('link', { name: 'Atur akses' }).click();
await admin.getByRole('button', { name: 'Cabut' }).click();
await admin.getByText('Akses dicabut.').waitFor();
lulus('admin memberi dan mencabut Premium');

const tamu = await halamanBaru();
for (const [lebar, tinggi] of [[360, 740], [1280, 800]]) {
  await tamu.setViewportSize({ width: lebar, height: tinggi });
  await siswa.setViewportSize({ width: lebar, height: tinggi });
  for (const [page, alamat] of [[tamu, '/simulasi/'], [tamu, '/ruang/asn/cpns/twk/'], [siswa, '/ruang/asn/cpns/'], [siswa, '/ruang/osn/osn-sma/'], [tamu, '/materi/'], [siswa, '/simulasi/'], [siswa, '/hasil/'], [siswa, '/dasbor/']]) {
    await page.goto(ALAMAT + alamat);
    const lebih = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(lebih <= 0, `${alamat} melebar ${lebih}px pada ${lebar}px`);
  }
  await potret(siswa, `${lebar}-dasbor`);
  await siswa.goto(`${ALAMAT}/simulasi/`);
  await potret(siswa, `${lebar}-simulasi`);
}
await tamu.goto(`${ALAMAT}/ruang/asn/cpns/twk/`);
await potret(tamu, 'desktop-kategori');
lulus('tidak ada halaman yang melebar');

await browser.close();
// Jam browser dimajukan paksa pada uji waktu habis, sehingga animasi pindah halaman terputus. Itu bukan galat situs.
assert.deepEqual(galat.filter((g) => !g.includes('Transition was aborted')), []);
console.log('Semua alur ujian lulus tanpa galat JavaScript.');
