<?php
/** wp eval-file tests/uji-tumbuh.php — kalender, pelacakan saluran, newsletter, artikel terkait, dan hadiah e-book. */

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Growth\ArticleExtras;
use RuangLulus\Core\Growth\ContentPlan;
use RuangLulus\Core\Growth\Newsletter;
use RuangLulus\Core\Growth\SocialChannel;
use RuangLulus\Core\Growth\Traffic;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;

$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    echo ($ok ? '  lulus  ' : '  GAGAL  ') . $name . "\n";
    $failed += $ok ? 0 : 1;
};
global $wpdb;

$savedPlan = get_option('rl_content_plan');
$savedJob = get_option('rl_newsletter_job');

// Kalender.
ContentPlan::start();
ContentPlan::tick(3, true);
ContentPlan::tick(3, true);
ContentPlan::tick(91, true);
$plan = ContentPlan::read();
$days = ContentPlan::days($plan['start']);
$check('kalender 90 hari', count($days) === 90);
$check('centang tidak ganda dan di luar rentang ditolak', $plan['done'] === [3]);
$check('satu artikel tiap pekan', count(array_filter($days, static fn (array $day): bool => $day['isArticle'])) === 13);

// Saluran.
$check('tautan bertanda saluran', str_contains(SocialChannel::WhatsApp->tag(home_url('/e-book/x/')), 'dari=wa'));
$long = str_repeat('Judul sangat panjang ', 30);
$x = SocialChannel::X->caption($long, 'd', home_url('/'), 'CPNS');
$check('teks X muat 280 (tautan dihitung 23)', mb_strlen(str_replace(SocialChannel::X->tag(home_url('/')), str_repeat('a', 23), $x)) <= 280);
$before = Traffic::results(1)['wa'];
Traffic::count(SocialChannel::WhatsApp, Traffic::VISIT);
Traffic::count(SocialChannel::WhatsApp, Traffic::CLICK);
$after = Traffic::results(1)['wa'];
$check('kunjungan dan klik tercatat', $after->visits === $before->visits + 1 && $after->clicks === $before->clicks + 1 && $after->visitors === $before->visitors);

// Newsletter.
$mails = [];
add_filter('pre_wp_mail', static function ($null, array $mail) use (&$mails): bool {
    $mails[] = $mail;

    return true;
}, 99, 2);
$post = static function (array $params): WP_REST_Response {
    $request = new WP_REST_Request('POST', '/ruang-lulus/v1/kabar');
    $request->set_body_params($params);

    return rest_do_request($request);
};
$email = 'uji-kabar-' . wp_rand() . '@contoh.test';
$check('di bawah 18 ditolak', $post(['email' => $email, 'dewasa' => false])->get_status() === 400 && Newsletter::find($email) === null);
$check('jebakan bot tidak menyimpan', $post(['email' => $email, 'dewasa' => true, 'situs' => 'x'])->get_status() === 200 && Newsletter::find($email) === null);
$check('pendaftaran menunggu konfirmasi', $post(['email' => $email, 'dewasa' => true])->get_status() === 200 && Newsletter::find($email)?->status === 'pending' && count($mails) === 1);
$check('yang belum konfirmasi tidak dikirimi', array_filter(Newsletter::active(), static fn (object $row): bool => $row->email === $email) === []);
$row = Newsletter::find($email);
$check('tautan setuju dan berhenti berbeda', Newsletter::link('setuju', $row) !== Newsletter::link('berhenti', $row));
$wpdb->update(Table::Subscribers->name(), ['status' => 'active'], ['id' => $row->id]);
delete_option('rl_newsletter_job');
$mails = [];
$check('antrean diterima', Newsletter::queue('Uji', 'Halo'));
$check('antrean kedua ditolak selama berjalan', ! Newsletter::queue('Uji 2', 'Halo'));
do_action('rl_newsletter_send');
$job = Newsletter::job();
$check('kiriman selesai dan ada tautan berhenti', $job['done'] && $job['sent'] >= 1 && str_contains(implode('', array_column($mails, 'message')), 'rl_kabar=berhenti'));
$exported = apply_filters('wp_privacy_personal_data_exporters', [])['ruang-lulus']['callback']($email);
$check('ekspor data memuat newsletter', str_contains((string) wp_json_encode($exported), $email));
apply_filters('wp_privacy_personal_data_erasers', [])['ruang-lulus']['callback']($email);
$check('hapus data menghapus langganan', Newsletter::find($email) === null);

// Hadiah dan artikel terkait.
$make = static fn (string $title, string $kind, string $file): int => (int) wp_insert_post([
    'post_type' => EbookType::NAME, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Isi.',
    'meta_input' => [Ebook::META => [...Ebook::DEFAULTS, 'kind' => $kind, 'file' => $file, 'file_name' => $file]],
]);
$article = $make('Contoh soal figural zebra', 'artikel', '');
$match = $make('Tips soal figural zebra', 'artikel', '');
$other = $make('Resep lain sama sekali', 'artikel', '');
$gift = $make('Rangkuman hadiah', 'ebook', 'x.pdf');
update_post_meta($article, '_rl_gift', $gift);
$check('hadiah pilihan penulis dipakai', ArticleExtras::giftFor(EbookRepository::find($article))?->id === $gift);
update_post_meta($article, '_rl_gift', $other);
$check('artikel tanpa file tidak jadi hadiah', ArticleExtras::giftFor(EbookRepository::find($article))?->id !== $other);
$related = array_column(EbookRepository::related(EbookRepository::find($article)), 'id');
$check('artikel paling mirip di urutan pertama', ($related[0] ?? 0) === $match);

foreach ([$article, $match, $other, $gift] as $id) {
    wp_delete_post($id, true);
}

// Kembalikan.
$savedPlan === false ? delete_option('rl_content_plan') : update_option('rl_content_plan', $savedPlan, false);
$savedJob === false ? delete_option('rl_newsletter_job') : update_option('rl_newsletter_job', $savedJob, false);
Newsletter::unschedule();

$failed === 0 ? WP_CLI::success('Semua uji pertumbuhan lulus.') : WP_CLI::error("{$failed} uji gagal.");
