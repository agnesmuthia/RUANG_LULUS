// ALAMAT=http://ruang-lulus.local ADMIN=admin SANDI=... node tests/uji-tumbuh.mjs
// Membuat satu artikel percobaan di situs uji, jadi jangan dijalankan di situs asli.
import { chromium } from 'playwright';

const ALAMAT = process.env.ALAMAT ?? 'http://localhost:8099';
const browser = await chromium.launch();
const galat = [];
const periksa = (ok, nama) => { if (!ok) throw new Error(`GAGAL: ${nama}`); console.log(`  lulus  ${nama}`); };

const halaman = async (konteks) => {
  const p = await konteks.newPage();
  p.on('pageerror', (e) => galat.push(e.message));
  return p;
};

const admin = await halaman(await browser.newContext({ viewport: { width: 1360, height: 900 } }));
await admin.goto(`${ALAMAT}/wp-login.php`);
await admin.fill('#user_login', process.env.ADMIN ?? 'admin');
await admin.fill('#user_pass', process.env.SANDI);
await admin.click('#wp-submit');
await admin.waitForURL('**/wp-admin/**');

const judul = `Contoh Soal TWK Uji ${Date.now()}`;
await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-ebook&tampil=tulis&kata=contoh%20soal%20twk`);
periksa(await admin.inputValue('#rl-keyword') === 'contoh soal twk', 'kata kunci terisi dari tautan');
await admin.fill('#rl-title', judul);
await admin.fill('#rl-summary', 'Contoh soal TWK beserta pembahasannya, disusun untuk latihan sebelum mengikuti seleksi kompetensi dasar.');
await admin.click('#rl-kerangka');
await admin.waitForFunction(() => document.querySelector('#rl-nilai').textContent.includes('dari 10'));
await admin.waitForTimeout(1700);
const nilai = await admin.textContent('#rl-nilai');
periksa(Number(nilai.split(' ')[0]) >= 6, `daftar periksa menghitung (${nilai})`);
periksa(await admin.locator('#rl-terkait button').count() > 0, 'saran artikel terkait muncul');
await admin.locator('#rl-terkait button').first().click();
await admin.screenshot({ path: 'foto/t/penulis.png', fullPage: true });
await admin.click('button[value="publish"]');
await admin.waitForSelector('.notice-success');
const alamat = await admin.getAttribute('a.button:has-text("Lihat di situs")', 'href');
periksa(Boolean(alamat), 'artikel terbit');

await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-tumbuh&alamat=${encodeURIComponent(alamat)}`);
periksa(await admin.inputValue('#rl-teks-wa').then((t) => t.includes('dari=wa') && t.includes(judul)), 'teks WhatsApp bertanda saluran');
periksa(await admin.locator('[data-salin]').count() === 6, 'enam saluran');
await admin.screenshot({ path: 'foto/t/bagikan.png', fullPage: true });

await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-tumbuh&tab=kalender`);
const mulai = admin.locator('button:has-text("Mulai")');
await mulai.click();
await admin.waitForSelector('input[data-hari]');
await admin.check('input[data-hari="1"]');
await admin.waitForFunction(() => document.querySelector('#rl-maju').textContent === '1');
await admin.reload();
periksa(await admin.isChecked('input[data-hari="1"]'), 'centang kalender tersimpan');
await admin.screenshot({ path: 'foto/t/kalender.png' });
await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-tumbuh&tab=newsletter`);
await admin.screenshot({ path: 'foto/t/newsletter.png', fullPage: true });

for (const lebar of [1280, 390]) {
  const konteks = await browser.newContext({ viewport: { width: lebar, height: 850 } });
  const p = await halaman(konteks);
  await p.goto(`${alamat}?dari=wa`);
  await p.waitForTimeout(600);
  await admin.goto(`${ALAMAT}/wp-admin/admin.php?page=rl-tumbuh&hari=7`);
  const wa = await admin.locator('.rl-saluran tbody tr').first().locator('td').allTextContents();
  periksa(Number(wa[0]) >= 1 && Number(wa[1]) >= 1, `kunjungan dari WhatsApp terhitung (${lebar}: ${wa.map((t) => t.trim()).join('/')})`);
  periksa(await p.locator('.rl-bagikan a').count() === 4, `tombol bagikan (${lebar})`);
  const lebih = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  periksa(lebih <= 0, `tidak melebar (${lebar}, ${lebih})`);
  await p.fill('.rl-kabar input[type=email]', `uji${lebar}${Date.now()}@contoh.test`);
  await p.check('.rl-kabar input[name=dewasa]');
  await p.click('.rl-kabar button');
  await p.waitForFunction(() => document.querySelector('.rl-kabar-jawaban').textContent.startsWith('Periksa'));
  periksa(true, `berlangganan (${lebar})`);
  await p.screenshot({ path: `foto/t/artikel-${lebar}.png`, fullPage: true });
  await konteks.close();
}

periksa(galat.length === 0, `tanpa galat JavaScript ${galat.join('; ')}`);
await browser.close();
console.log('Semua uji pertumbuhan di peramban lulus.');
