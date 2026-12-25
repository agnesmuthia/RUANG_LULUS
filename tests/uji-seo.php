<?php

/**
 * Pengujian SEO harian dan iklan. Jalankan HANYA di situs uji, karena membuat dan menghapus data:
 *
 *     wp eval-file tests/uji-seo.php
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Ads\AdSettings;
use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Ads\AgeTreatment;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Seo;
use RuangLulus\Core\Growth\DailyRun;
use RuangLulus\Core\Growth\IndexNow;
use RuangLulus\Core\Growth\SearchQueries;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Growth\SitePage;
use RuangLulus\Core\Growth\SitePages;
use RuangLulus\Core\Growth\TopicIdeas;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Article;

if (wp_get_environment_type() === 'production' && getenv('RL_UJI') !== 'ya') {
    WP_CLI::error('Situs ini bertipe production. Jalankan di situs uji, atau set RL_UJI=ya bila ini memang situs uji.');
}

$failures = 0;
$check = static function (string $label, bool $passed) use (&$failures): void {
    $failures += $passed ? 0 : 1;
    WP_CLI::log(($passed ? '  lulus  ' : '  GAGAL  ') . $label);
};
$options = ['rl_seo_enabled', 'rl_seo_report', 'rl_seo_log', 'rl_search_queries', 'rl_indexnow_key', 'rl_indexnow_sent', 'rl_ads', 'blog_public'];
$before = array_combine($options, array_map(static fn (string $name): mixed => get_option($name, null), $options));
array_walk($options, static fn (string $name) => $name === 'blog_public' ? update_option($name, 1) : delete_option($name));
$terms = get_option('rl_seeded_categories');
$ids = [];
$users = [];
$write = static function (string $title, string $category, array $more = []) use (&$ids, $terms): WP_Post {
    $id = wp_insert_post($more + ['post_type' => Article::NAME, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Isi pendek.']);
    wp_set_object_terms($id, [$terms[$category]], CategoryTaxonomy::NAME);
    $ids[] = $id;

    return get_post($id);
};
$status = array_map(static fn (int $id): string => (string) get_term_meta($id, CategoryTaxonomy::META_STATUS, true), $terms);
update_term_meta($terms['asn/cpns/tiu'], CategoryTaxonomy::META_STATUS, CategoryStatus::Preparing->value);
Catalog::forget();

WP_CLI::log('Pemeriksaan harian');
$plain = $write('Uji Lambang Negara', 'asn/cpns/twk/pancasila');
$good = $write('Uji Deret', 'asn/cpns/tiu/numerik', ['post_excerpt' => str_repeat('Belajar deret angka. ', 5), 'post_content' => str_repeat('kata ', 400) . '<img src="a.png">']);
$twin = $write('Uji Kembar', 'scholarship/lpdp', ['post_excerpt' => 'Pendek.']);
$write('Uji Kembar', 'scholarship/lpdp');
$private = $write('Uji Draf', 'asn/cpns/twk/pancasila', ['post_status' => 'draft']);
$pages = SitePages::all();
$urls = array_column($pages, 'url');
$findings = array_column(SiteAudit::run($pages), null, 'title');
$names = static fn (string $title): array => array_column($findings[$title]['pages'] ?? [], 'name');
$check('halaman publik ikut diperiksa', in_array(get_permalink($plain), $urls, true) && in_array(home_url('/'), $urls, true));
$check('draf dan halaman akun tidak ikut', ! in_array(get_permalink($private), $urls, true) && ! in_array(Pages::url('dasbor'), $urls, true));
$check('kategori yang belum dibuka tidak ikut', ! in_array(Catalog::find($terms['asn/cpns/tiu'])->url, $urls, true));
$check('materi tanpa kutipan ditandai', in_array('Uji Lambang Negara', $names('Belum punya deskripsi'), true) && ! in_array('Uji Deret', $names('Belum punya deskripsi'), true));
$check('judul kembar ditandai', array_count_values($names('Judulnya sama dengan halaman lain'))['Uji Kembar'] === 2);
$check('deskripsi pendek ditandai', in_array('Uji Kembar', $names('Deskripsi terlalu pendek'), true));
$check('materi tipis ditandai', in_array('Uji Lambang Negara', $names('Isi materi masih tipis'), true) && ! in_array('Uji Deret', $names('Isi materi masih tipis'), true));
$check('submateri yang tertutup tidak perlu dibuka', ! in_array('Numerik', $names('Materinya terbit, tetapi halaman kategorinya belum masuk Google'), true));
$check('gambar tanpa teks pengganti ditandai', $names('Gambar tanpa teks pengganti') === ['Uji Deret']);
$check('kategori tertutup yang punya materi ditandai', in_array('TIU', $names('Materinya terbit, tetapi halaman kategorinya belum masuk Google'), true));
$check('judul materi memuat bidang dan ujiannya', Seo::postTitle($plain) === 'Uji Lambang Negara - Materi TWK CPNS');
$check('judul panjang memakai akhiran yang lebih pendek', Seo::postTitle($write('Nasionalisme: pengertian dan sikap sehari-hari', 'asn/cpns/twk/nasionalisme')) === 'Nasionalisme: pengertian dan sikap sehari-hari - TWK CPNS');
$check('topik yang sudah punya materi tidak disarankan lagi', ! array_any(TopicIdeas::next(), static fn (array $idea): bool => $idea['phrase'] === 'materi Pancasila TWK CPNS'));

WP_CLI::log('Panduan SKD CPNS');
$samples = array_merge(...array_map(CivilGuide::samples(...), ['twk', 'tiu', 'tkp']));
$check('contoh soal hanya dari paket gratis yang sudah terbit', array_all($samples, static fn (object $question): bool => $question->packet === CivilGuide::trialExam()->packet && $question->status === 'published' && (int) CivilGuide::trialExam()->min_tier === Tier::Free->value));
$check('tanpa soal terbit, halamannya tidak masuk Google', Seo::isEmptyListing(Pages::id('contoh-soal-twk-cpns')) === (CivilGuide::samples('twk') === []));
$check('batas umum sama dengan paket simulasi', array_all(CivilGuide::facts()['sections'], static fn (array $section, string $slug): bool => CivilGuide::trialExam() === null || array_any(CivilGuide::trialExam()->sections, static fn (object $row): bool => (int) $row->term_id === (int) $terms["asn/cpns/{$slug}"] && (int) $row->question_count === $section['questions'] && (int) $row->passing_score === $section['threshold'])));
$check('nilai tertinggi 550', CivilGuide::maximum() === 550);

DailyRun::run();
$check('hasil tersimpan, paling banyak tiga pekerjaan', DailyRun::report()['pages'] === count(SitePages::all()) && count(DailyRun::tasks()) <= 3 && DailyRun::tasks() !== []);
$check('situs di komputer sendiri bukan pekerjaan harian', ! in_array('Situs masih di komputermu', array_column(DailyRun::tasks(), 'title'), true));
$check('saat mati, tidak ada yang dikirim', str_contains(DailyRun::log()[0]['note'], 'sedang mati'));
SiteAudit::openCategories();
$check('tombol buka kategori membuka bidangnya, bukan submaterinya', Catalog::find($terms['asn/cpns/tiu'])->status === CategoryStatus::Open && ! in_array('Materinya terbit, tetapi halaman kategorinya belum masuk Google', array_column(SiteAudit::run(SitePages::all()), 'title'), true));
DailyRun::toggle(true);
$check('jadwal terpasang saat dinyalakan', DailyRun::nextRun() > time());
DailyRun::toggle(false);
$check('jadwal hilang saat dimatikan', DailyRun::nextRun() === null);

WP_CLI::log('Kabar ke mesin pencari');
$requests = [];
$code = 200;
$fake = static function (mixed $response, array $args, string $url) use (&$requests, &$code): array {
    $requests[] = [$url, json_decode($args['body'] ?? '', true)];

    return ['response' => ['code' => $code, 'message' => ''], 'body' => '', 'headers' => [], 'cookies' => []];
};
add_filter('pre_http_request', $fake, 10, 3);
$page = static fn (string $path, string $changed): SitePage => new SitePage($path, "https://contoh.id/{$path}", $path, '', '', $changed);
$offline = IndexNow::submit([$page('a', '1')]);
$check('situs di komputer sendiri tidak mengirim apa pun', $offline['sent'] === 0 && $requests === []);
add_filter('pre_option_home', $online = static fn (): string => 'https://contoh.id');
$code = 500;
$check('kegagalan tidak dianggap terkirim', IndexNow::submit([$page('a', '1')])['sent'] === 0);
$code = 200;
$check('halaman baru dikirim', IndexNow::submit([$page('a', '1'), $page('b', '1')])['sent'] === 2);
[$url, $body] = end($requests);
$check('kunci dan alamatnya cocok', $body['host'] === 'contoh.id' && $body['keyLocation'] === "https://contoh.id/{$body['key']}.txt" && preg_match('/^[a-f0-9]{32}$/', $body['key']) === 1);
$check('halaman yang sama tidak dikirim ulang', IndexNow::submit([$page('a', '1'), $page('b', '1')])['sent'] === 0);
IndexNow::submit([$page('a', '2')]);
$check('hanya yang berubah atau terhapus yang dikirim', end($requests)[1]['urlList'] === ['https://contoh.id/a', 'https://contoh.id/b']);
update_option('blog_public', 0);
$check('situs yang disembunyikan tidak mengirim', IndexNow::submit([$page('a', '3')])['sent'] === 0);
remove_filter('pre_option_home', $online);
remove_filter('pre_http_request', $fake);

WP_CLI::log('Kata kunci dari Search Console');
$file = wp_tempnam('kueri');
file_put_contents($file, "\xEF\xBB\xBFTop queries,Clicks,Impressions,CTR,Position\nsoal twk cpns,3,\"1,200\",0.25%,8.4\nruang lulus,40,90,44%,1.1\njarang,0,2,0%,9\n");
$check('CSV berbahasa Inggris terbaca', SearchQueries::import($file) === 3 && SearchQueries::stored()['rows'][0]['impressions'] === 1200);
$check('yang disarankan hanya posisi 4 sampai 20', array_column(SearchQueries::opportunities(), 'query') === ['soal twk cpns']);
file_put_contents($file, "Kueri teratas;Klik;Tayangan;CTR;Posisi\nmateri tiu;1;30;3,3%;12,5\n");
SearchQueries::import($file);
$check('CSV berbahasa Indonesia terbaca', SearchQueries::stored()['rows'][0]['position'] === 12.5);
require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
$zip = "{$file}.zip";
new PclZip($zip)->create([
    [PCLZIP_ATT_FILE_NAME => 'Countries.csv', PCLZIP_ATT_FILE_CONTENT => "Country,Clicks,Impressions,CTR,Position\nIndonesia,9,900,1%,5\n"],
    [PCLZIP_ATT_FILE_NAME => 'Queries.csv', PCLZIP_ATT_FILE_CONTENT => "Top queries,Clicks,Impressions,CTR,Position\ntryout cpns,1,50,2%,6\n"],
]);
$check('ZIP: yang dibaca tabel kata kunci, bukan negara', SearchQueries::import($zip) === 1 && SearchQueries::stored()['rows'][0]['query'] === 'tryout cpns');
file_put_contents($file, "nama,umur\na,1\n");
$refused = false;

try {
    SearchQueries::import($file);
} catch (RuntimeException) {
    $refused = true;
}

$check('file lain ditolak dan data lama tetap ada', $refused && SearchQueries::stored()['rows'][0]['query'] === 'tryout cpns');

WP_CLI::log('Iklan');
$cpns = Catalog::find($terms['asn/cpns/twk']);
$print = static function (?int $userId, RuangLulus\Core\Catalog\Category $category): string {
    wp_set_current_user((int) $userId);
    // Satu halaman hanya boleh berisi satu iklan, jadi penandanya dikembalikan untuk setiap percobaan.
    new ReflectionProperty(AdSlot::class, 'isPrinted')->setValue(null, false);

    return AdSlot::html($category);
};
$student = static function (string $birth) use (&$users): int {
    $id = wp_insert_user(['user_login' => 'uji-iklan-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => 'rl_student']);
    update_user_meta($id, 'rl_birth_date', $birth);

    return $users[] = $id;
};
$adult = $student('1995-01-01');
$minor = $student(gmdate('Y-m-d', strtotime('-15 years')));
$member = $student('1995-01-01');
Entitlements::grant($member, Tier::Premium, $terms['scholarship/lpdp'], 30, 'uji');
$check('bawaannya mati', $print(null, $cpns) === '' && AdSettings::adsTxt() === '');
AdSettings::save(['client' => 'pub-123', 'slot' => 'abc', 'enabled' => '1']);
$check('nomor yang salah ditolak dan iklan tetap mati', AdSettings::all()['client'] === '' && ! AdSettings::isOn());
AdSettings::save(['client' => '<script src="…?client=ca-pub-1234567890123456">', 'slot' => '<ins data-ad-slot="9876543210"></ins>']);
$check('mengisi nomor tidak otomatis menyalakan iklan', $print(null, $cpns) === '' && AdSettings::adsTxt() === "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n");
AdSettings::save(['client' => 'ca-pub-1234567890123456', 'slot' => '9876543210', 'enabled' => '1']);
$html = $print(null, $cpns);
$check('pengunjung melihat iklan yang tidak dipersonalisasi', str_contains($html, 'data-ad-slot="9876543210"') && strpos($html, 'requestNonPersonalizedAds = 1') < strpos($html, 'push({})'));
$check('hanya satu iklan per halaman', AdSlot::html($cpns) === '');
$check('akun gratis dewasa melihat iklan', $print($adult, $cpns) !== '');
$check('siswa di bawah 18 tahun bebas iklan', $print($minor, $cpns) === '');
$check('member bebas iklan di semua ujian', $print($member, $cpns) === '');
$check('admin hanya melihat kotak contoh', str_contains($admin = $print((int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0], $cpns), 'is-contoh') && ! str_contains($admin, 'adsbygoogle'));
$check('halaman SD tanpa iklan', $print(null, Catalog::find($terms['osn/osn-sd'])) === '' && $print(null, Catalog::childrenOf($terms['sekolah/tka-sd'])[0]) === '');
$check('halaman SMP dan SMA memakai penanda usia', AgeTreatment::for(Catalog::find($terms['osn/osn-smp'])) === AgeTreatment::Child && str_contains($print(null, Catalog::find($terms['sekolah/tka-sma'])), 'data-tag-for-age-treatment="2"') && ! str_contains($html, 'age-treatment'));

wp_set_current_user(0);
array_walk($ids, static fn (int $id) => wp_delete_post($id, true));
require_once ABSPATH . 'wp-admin/includes/user.php';
array_walk($users, static fn (int $id) => wp_delete_user($id));
array_walk($status, static fn (string $value, string $key) => update_term_meta($terms[$key], CategoryTaxonomy::META_STATUS, $value));
array_walk($before, static fn (mixed $value, string $name) => $value === null ? delete_option($name) : update_option($name, $value));
DailyRun::schedule();
@unlink($file);
@unlink($zip);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
