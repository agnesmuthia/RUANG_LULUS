<?php

/**
 * Pengujian materi dan pesan masuk. Jalankan HANYA di situs uji, karena membuat dan menghapus data:
 *
 *     wp eval-file tests/uji-pojok.php
 */

use RuangLulus\Core\Account\AccountCleanup;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Contact\MessageKind;
use RuangLulus\Core\Contact\MessageRepository;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\ArticleSeeder;
use RuangLulus\Core\Knowledge\Recommendations;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Plans\PlanSeeder;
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
$terms = get_option('rl_seeded_categories');
[$cpns, $twk, $pancasila, $numerik, $lpdp] = array_map(
    static fn (string $key): int => $terms[$key],
    ['asn/cpns', 'asn/cpns/twk', 'asn/cpns/twk/pancasila', 'asn/cpns/tiu/numerik', 'scholarship/lpdp'],
);
$ids = [];
$write = static function (string $title, int $term, string $status = 'publish') use (&$ids): int {
    $id = wp_insert_post(['post_type' => Article::NAME, 'post_status' => $status, 'post_title' => $title, 'post_content' => 'Isi uji.']);
    wp_set_object_terms($id, [$term], CategoryTaxonomy::NAME);

    return $ids[] = $id;
};

WP_CLI::log('Materi');
$before = wp_count_posts(Article::NAME)->draft;
ArticleSeeder::run();
$check('draf contoh tidak dibuat dua kali', wp_count_posts(Article::NAME)->draft === $before);
$general = $write('Umum CPNS', $cpns);
$weak = $write('Pancasila', $pancasila);
$strong = $write('Numerik', $numerik);
$write('Draf', $pancasila, 'draft');

// Tulisan lama di rubrik yang dihapus kembali menjadi draf, isinya tetap ada.
$old = $write('Sejarah lama', $pancasila);
wp_insert_term('Sejarah', Article::RUBRIC, ['slug' => 'sejarah']);
wp_set_object_terms($old, 'sejarah', Article::RUBRIC);
delete_option('rl_retired_rubrics');
ArticleSeeder::run();
$check('tulisan sejarah menjadi draf, bukan terhapus', get_post_status($old) === 'draft');
$write('LPDP', $lpdp);
$found = static fn (array $scores, int $exam): array => array_column(Recommendations::for($scores, $exam), 'ID');
$check('materi terlemah tampil lebih dulu, tulisan umum terakhir', $found([$numerik => 0.9, $pancasila => 0.2], $cpns) === [$weak, $strong, $general]);
$check('urutan mengikuti nilai', $found([$numerik => 0.1, $pancasila => 0.2], $cpns) === [$strong, $weak, $general]);
$check('draf dan ujian lain tidak ikut tampil', $found([$pancasila => 0.0], $cpns) === [$weak, $general]);

WP_CLI::log('Harga langganan');
$prices = static fn (): array => array_map(static fn (Plan $plan): int => $plan->price, PlanRepository::all());
$original = $wpdb->get_results($wpdb->prepare('SELECT id, price, sale_price FROM %i', Table::Plans->name()), ARRAY_A);
$check('harga awal bulanan dan tahunan', $prices() === [35_000, 99_000, 59_000, 149_000]);
$wpdb->update(Table::Plans->name(), ['price' => 350_000], ['slug' => 'premium-tahunan']);
$wpdb->update(Table::Plans->name(), ['price' => 500_000], ['slug' => 'pro-tahunan']);
update_option('rl_seeded_plans', 1);
PlanSeeder::run();
$check('harga bawaan lama diganti, harga pilihan pengelola tetap', $prices() === [35_000, 99_000, 59_000, 500_000]);

foreach ($original as $row) {
    $wpdb->update(Table::Plans->name(), ['price' => $row['price'], 'sale_price' => $row['sale_price']], ['id' => $row['id']]);
}

WP_CLI::log('Pesan masuk');
$email = 'minta-uji@example.com';
$id = MessageRepository::add(MessageKind::Complaint, $twk, 'Soal uji permintaan', $email);
$old = MessageRepository::add(MessageKind::Other, 0, 'Permintaan lama', '');
$wpdb->update(Table::Requests->name(), ['created_at' => Time::now('-181 days')], ['id' => $old]);
AccountCleanup::run();
$left = array_map(intval(...), array_column(MessageRepository::latest(), 'id'));
$check('permintaan lama terhapus, yang baru tetap ada', in_array($id, $left, true) && ! in_array($old, $left, true));
$export = apply_filters('wp_privacy_personal_data_exporters', [])['ruang-lulus']['callback']($email, 1);
$check('ekspor data pribadi memuat permintaan', $export['data'][0]['group_id'] === 'ruang-lulus-pesan');
$erased = apply_filters('wp_privacy_personal_data_erasers', [])['ruang-lulus']['callback']($email, 1);
$check('penghapusan data pribadi ikut menghapus permintaan', $erased['items_removed'] && MessageRepository::byEmail($email) === []);
$check('email kosong tidak menghapus permintaan anonim', MessageRepository::deleteByEmail('') === 0);

array_walk($ids, static fn (int $id) => wp_delete_post($id, true));

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
