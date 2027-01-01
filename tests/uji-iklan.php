<?php

/**
 * Pengujian kata kunci beranda, hasil iklan, dan asal pembelian. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-iklan.php
 */

use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\Seo;
use RuangLulus\Core\Growth\Keywords;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Marketing\CampaignResult;
use RuangLulus\Core\Marketing\Campaigns;
use RuangLulus\Core\Marketing\Channel;
use RuangLulus\Core\Marketing\Verdict;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Support\Time;

if (wp_get_environment_type() === 'production' && getenv('RL_UJI') !== 'ya') {
    WP_CLI::error('Situs ini bertipe production. Jalankan di situs uji, atau set RL_UJI=ya bila ini memang situs uji.');
}

global $wpdb;

$failures = 0;
$check = static function (string $label, bool $passed) use (&$failures): void {
    $failures += $passed ? 0 : 1;
    WP_CLI::log(($passed ? '  lulus  ' : '  GAGAL  ') . $label);
};
add_filter('pre_wp_mail', static fn (): bool => true);
$terms = get_option('rl_seeded_categories');
$data = require RL_CORE_DIR . '/data/kata-kunci.php';

WP_CLI::log('Kata kunci');
$targets = array_merge(array_keys($data['pages']), ...array_map(static fn (array $group): array => [...$group['exams'], ...array_filter($group['links'], static fn (string $target): bool => ! str_starts_with($target, 'halaman:'))], $data['groups']));
$check('semua tujuan ada di daftar kategori', array_all($targets, static fn (string $path): bool => isset($terms[$path])));
$check('judul paling panjang 60 dan deskripsi 100 sampai 160 huruf', array_all($data['pages'], static fn (array $page): bool => mb_strlen($page[0]) <= SiteAudit::TITLE_LENGTH && mb_strlen($page[1]) >= 100 && mb_strlen($page[1]) <= 160));
$open = array_unique(array_filter(array_map(static fn (object $exam): string => $exam->packet === '' ? '' : (Catalog::examOf((int) $exam->term_id)->name ?? ''), ExamRepository::open())));
$check('beranda hanya menyebut ujian yang soalnya terbit', array_all(Keywords::ready(), static fn (array $group): bool => $group['packets'] > 0 && array_all($group['links'], static fn (array $link): bool => $link['isReady'] && $link['url'] !== '')) && (Keywords::ready() === []) === ($open === []));
$check('judul beranda dan nama situs muat 60 huruf', mb_strlen(Keywords::homeTitle() . ' | ' . get_bloginfo('name')) <= SiteAudit::TITLE_LENGTH);
$check('deskripsi beranda muat 160 huruf', mb_strlen(Keywords::homeDescription()) <= 160);
$exams = Table::Exams->name();
$published = $wpdb->get_col("SELECT id FROM {$exams} WHERE status = 'published'");
$wpdb->query("UPDATE {$exams} SET status = 'draft' WHERE status = 'published'");
Keywords::forget();
$check('tanpa soal terbit, tidak ada ujian yang disebut', Keywords::ready() === [] && Keywords::homeTitle() === 'Latihan Soal dan Simulasi Ujian Online' && Keywords::forCategory(Catalog::find($terms['sekolah/tka-smp']), isTitle: true) === '');
$published === [] || $wpdb->query("UPDATE {$exams} SET status = 'published' WHERE id IN (" . implode(',', array_map(intval(...), $published)) . ')');
Keywords::forget();
$custom = Catalog::find($terms['sekolah/tka-smp']);
$key = CategoryTaxonomy::META_SEO_TITLE;
$oldTitle = get_term_meta($custom->id, $key, true);
update_term_meta($custom->id, $key, 'Judul buatan admin');
$check('Judul SEO buatan admin tetap didahulukan', Seo::categoryTitle($custom) === 'Judul buatan admin');
$oldTitle === '' ? delete_term_meta($custom->id, $key) : update_term_meta($custom->id, $key, $oldTitle);

WP_CLI::log('Hasil iklan');
$hadCampaigns = Campaigns::exist();
$ad = Campaigns::create('Uji Video CPNS', Channel::Google, home_url('/ruang/asn/cpns/'));
$twin = Campaigns::create('Uji Video CPNS', Channel::Google, home_url('/'));
parse_str((string) wp_parse_url(Campaigns::link($ad), PHP_URL_QUERY), $query);
$check('tautan memuat penanda iklan', $query === ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => $ad->code]);
$check('nama yang sama mendapat kode berbeda', $twin->code === "{$ad->code}-2" && Campaigns::findByCode($twin->code)->id === $twin->id);
$check('nama sangat panjang tetap mendapat kode yang sah', preg_match(Campaigns::CODE, ($long = Campaigns::create(str_repeat('iklan panjang ', 8), Channel::WhatsApp, home_url('/')))->code) === 1);
$check('kode aneh ditolak', Campaigns::findByCode("x' OR 1=1") === null && Campaigns::findByCode('') === null);
$today = current_datetime();
Campaigns::countVisit((int) $ad->id);
Campaigns::countVisit((int) $ad->id);
Campaigns::saveSpend((int) $ad->id, $today->format('Y-m-d'), 70_000);
Campaigns::saveSpend((int) $ad->id, $today->format('Y-m-d'), 50_000);
Campaigns::saveSpend((int) $ad->id, $today->modify('-10 days')->format('Y-m-d'), 30_000);
$result = Campaigns::results(7)[(int) $ad->id];
$check('biaya tanggal yang sama diganti, bukan ditambah', $result->spend === 50_000 && $result->visits === 2);
$check('rentang waktu memisahkan biaya lama', Campaigns::results(30)[(int) $ad->id]->spend === 80_000 && Campaigns::results(0)[(int) $ad->id]->spend === 80_000);

$check('laba, ROI, dan biaya per pembeli', ($sample = new CampaignResult(200_000, 400, 30, 8, 280_000))->profit() === 80_000 && $sample->roi() === 40.0 && $sample->costPerVisit() === 500.0 && $sample->costPerOrder() === 25_000.0);
$check('tanpa biaya, ROI tidak dihitung', new CampaignResult(0, 5, 0, 1, 35_000)->roi() === null);
$check('kesimpulannya sesuai data', array_map(static fn (CampaignResult $row): Verdict => $row->verdict(), [
    new CampaignResult(), new CampaignResult(0, 10), new CampaignResult(50_000, 99), new CampaignResult(50_000, 100),
    new CampaignResult(50_000, 60, 5, 2, 70_000), $sample, new CampaignResult(200_000, 400, 30, 2, 70_000),
]) === [Verdict::Idle, Verdict::NoSpend, Verdict::TooEarly, Verdict::Loss, Verdict::EarlyProfit, Verdict::Profit, Verdict::Loss]);

WP_CLI::log('Asal pembelian');
$request = static function (string $code): int {
    $request = new WP_REST_Request('POST', '/ruang-lulus/v1/kunjungan');
    $request->set_param('kode', $code);

    return @rest_do_request($request)->get_status();
};
$visits = static fn (): int => Campaigns::results(7)[(int) $ad->id]->visits;
unset($_COOKIE[Attribution::COOKIE]);
$check('kunjungan dari tautan dihitung', $request($ad->code) === 204 && $visits() === 3);
$_COOKIE[Attribution::COOKIE] = $ad->code;
$check('peramban yang sama tidak dihitung dua kali', $request($ad->code) === 204 && $visits() === 3);
$check('kode yang tidak dikenal diabaikan tanpa pesan', $request('kode-asing') === 204 && $visits() === 3);
$signUp = static function (int $age) use ($terms): WP_User {
    $username = 'uji-iklan-' . strtolower(wp_generate_password(8, false));
    $input = ['full_name' => 'Uji Iklan', 'username' => $username, 'password' => 'kalimat sandi coba', 'birth_date' => gmdate('Y-m-d', strtotime("-{$age} years -1 day")), 'guardian_email' => "wali-{$username}@example.com", 'goal' => (int) $terms['asn/cpns'], 'agree' => true];
    Registration::register($input);
    // Mendaftar ulang sebelum akunnya aktif.
    Registration::register($input);

    return get_user_by('login', $username);
};
$adult = $signUp(25);
$minor = $signUp(15);
$check('dua pendaftar dihitung, pendaftaran ulang tidak', Campaigns::results(7)[(int) $ad->id]->signups === 2);
$check('asal iklan tidak ditulis di akun anak', Attribution::originOf($minor->ID) === '');
unset($_COOKIE[Attribution::COOKIE]);
$check('tanpa cookie, akun baru dewasa tetap dikenali dan akun anak tidak', Attribution::campaignFor($adult->ID) === (int) $ad->id && Attribution::campaignFor($minor->ID) === 0);
$_COOKIE[Attribution::COOKIE] = $twin->code;
$check('klik terakhir yang dipakai', Attribution::campaignFor($adult->ID) === (int) $twin->id);
unset($_COOKIE[Attribution::COOKIE]);
$order = static function (int $campaign, string $status, int $amount, string $decided = 'now') use ($adult): int {
    $id = OrderRepository::create([
        'code' => 'UJ' . strtoupper(bin2hex(random_bytes(4))), 'user_id' => $adult->ID, 'plan_id' => 0, 'tier' => 1, 'term_id' => 0, 'days' => 30,
        'campaign_id' => $campaign, 'price' => $amount, 'amount' => $amount, 'method' => 'transfer', 'decided_at' => Time::now($decided),
    ]);
    OrderRepository::move($id, [OrderStatus::Pending], OrderStatus::from($status));

    return $id;
};
$organic = Campaigns::results(7)[0];
$orders = [$order((int) $ad->id, 'paid', 99_123), $order((int) $ad->id, 'claimed', 35_000), $order((int) $ad->id, 'paid', 35_000, '-20 days'), $order(0, 'paid', 59_000)];
$result = Campaigns::results(7);
$check('hanya pesanan lunas pada rentangnya yang menjadi uang masuk', $result[(int) $ad->id]->orders === 1 && $result[(int) $ad->id]->revenue === 99_123 && Campaigns::results(30)[(int) $ad->id]->orders === 2);
$check('pembelian tanpa iklan dipisahkan', $result[0]->orders === $organic->orders + 1 && $result[0]->revenue === $organic->revenue + 59_000);
$check('iklan yang punya pesanan tidak bisa dihapus', ! Campaigns::delete((int) $ad->id) && Campaigns::find((int) $ad->id) !== null);
$check('iklan tanpa pesanan bisa dihapus', Campaigns::delete((int) $long->id) && Campaigns::find((int) $long->id) === null);

foreach ($orders as $id) {
    $wpdb->delete(Table::Orders->name(), ['id' => $id]);
}

Registration::delete($adult->ID);
Registration::delete($minor->ID);
Campaigns::delete((int) $ad->id);
Campaigns::delete((int) $twin->id);
$check('data uji bersih kembali', Campaigns::exist() === $hadCampaigns);

$failures === 0 ? WP_CLI::success('Semua uji kata kunci dan iklan lulus.') : WP_CLI::error("{$failures} uji gagal.");
