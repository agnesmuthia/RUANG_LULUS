<?php

/**
 * Pengujian OSN: isian singkat, paket setengah gratis, dan batas baca materi. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-osn.php
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Catalog\Olympiad;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Knowledge\LessonImporter;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImporter;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\ShortAnswer;

if (wp_get_environment_type() === 'production' && getenv('RL_UJI') !== 'ya') {
    WP_CLI::error('Situs ini bertipe production. Jalankan di situs uji, atau set RL_UJI=ya bila ini memang situs uji.');
}

global $wpdb;

$failures = 0;
$check = static function (string $label, bool $passed) use (&$failures): void {
    $failures += $passed ? 0 : 1;
    WP_CLI::log(($passed ? '  lulus  ' : '  GAGAL  ') . $label);
};
$student = static fn (): int => wp_insert_user([
    'user_login' => 'uji-osn-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT,
    'user_email' => wp_generate_password(8, false) . '@example.com',
]);
$csv = static function (array $columns, array $rows): string {
    $file = wp_tempnam('uji.csv');
    $stream = fopen($file, 'wb');
    fputcsv($stream, $columns, ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($stream, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), $columns), ',', '"', '');
    }

    fclose($stream);

    return $file;
};
$admin = (int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0];
wp_set_current_user($admin);
$terms = get_option('rl_seeded_categories');
[$level, $stage, $field] = [$terms['osn/osn-sma'], $terms['osn/osn-sma/osn-k'], $terms['osn/osn-sma/informatika']];

WP_CLI::log('Struktur');
$check('tiga jenjang', array_column(Olympiad::levels(), 'name') === ['OSN SD', 'OSN SMP', 'OSN SMA']);
$names = array_column(Catalog::childrenOf($level), 'name');
$check('SMA punya tiga tahap dan sembilan bidang', array_slice($names, 0, 3) === ['OSN-K', 'OSN-P', 'OSN Nasional'] && count($names) === 12);
$check('tahap dibedakan dari bidang', count(array_filter(Catalog::childrenOf($level), Olympiad::isStage(...))) === 3);

WP_CLI::log('Isian singkat');
$options = [(object) ['id' => 7, 'body' => '1024'], (object) ['id' => 8, 'body' => 'ABBA']];
$check('spasi, titik ribuan, dan huruf besar diabaikan', ShortAnswer::match(' 1.024 ', $options) === 7 && ShortAnswer::match('ab ba', $options) === 8);
$check('koma dan titik desimal sama', ShortAnswer::match('1,5', [(object) ['id' => 3, 'body' => '1.5']]) === 3);
$check('jawaban lain dan kosong tidak cocok', ShortAnswer::match('1025', $options) === null && ShortAnswer::match(' ', $options) === null);
$row = static fn (int $n, array $changes = []): array => $changes + [
    'kode' => "UJI-OSN-{$n}", 'paket' => 'uji-osn', 'kategori' => 'osn/osn-sma/informatika', 'topik' => 'Uji', 'indikator' => 'Uji', 'level' => 'beginner',
    'tipe' => 'isian', 'pertanyaan' => "Rahasia nomor {$n}<pre>if (a &lt; b)\n    x();</pre>", 'kunci_isian' => "{$n} | angka {$n}", 'pembahasan' => 'Uji',
    'tahun_acuan' => 2026, 'sumber_nama' => 'Uji', 'label_asal' => "Soal uji nomor {$n}",
];
$columns = QuestionCsv::columns();
$bad = QuestionImporter::run($csv($columns, [$row(1, ['kunci_isian' => '']), $row(2, ['tipe' => 'uraian'])]), false, false);
$check('kunci kosong dan tipe asing ditolak', count(array_filter($bad['errors'], static fn (string $e): bool => str_contains($e, 'Kunci isian') || str_contains($e, 'uraian'))) === 2);
$rows = [...array_map($row, range(1, 9)), $row(10, ['tipe' => '', 'kunci_isian' => '', 'opsi_a' => 'Ya', 'opsi_b' => 'Tidak', 'skor_a' => 1, 'skor_b' => 0])];
$check('sepuluh soal masuk', QuestionImporter::run($csv($columns, $rows), false, false)['created'] === 10);
$ids = QuestionRepository::ids(['packet' => 'uji-osn']);
$first = QuestionRepository::find(QuestionRepository::idByCode('UJI-OSN-1'));
$check('isian, asal soal, dan indentasi kode tersimpan', $first->type === 'short' && $first->origin === 'Soal uji nomor 1' && str_contains($first->body, "a &lt; b)\n    x();"));
$file = wp_tempnam('ekspor.csv');
file_put_contents($file, QuestionCsv::export($ids));
$check('ekspor bisa diimpor tanpa perubahan', QuestionImporter::run($file, false, true)['errors'] === [] && count(QuestionRepository::revisions((int) $first->id)) === 1);
$wpdb->query($wpdb->prepare("UPDATE %i SET status = 'published' WHERE packet = 'uji-osn'", Table::Questions->name()));

WP_CLI::log('Paket setengah gratis');
$examId = ExamRepository::save([
    'term_id' => $stage, 'title' => 'Uji OSN Paket 1', 'description' => '', 'duration_minutes' => 100, 'slug' => 'uji-osn', 'status' => 'published',
    'packet' => 'uji-osn', 'min_tier' => 0, 'free_questions' => 5, 'shuffle_questions' => 0,
], [['term_id' => $field, 'question_count' => 10, 'passing_score' => 3]]);
$user = $student();
$attemptId = AttemptService::startExam($user, $examId);
$attempt = AttemptRepository::findOwned($attemptId, $user);
$items = AttemptRepository::items($attemptId);
$codes = array_column(array_column($items, 'question'), 'code');
$check('bagian gratis selalu soal pertama sesuai urutan file', (int) $attempt->open_count === 5 && array_slice($codes, 0, 5) === array_map(static fn (int $n): string => "UJI-OSN-{$n}", range(1, 5)));
$check('waktunya sebanding', abs(AttemptService::secondsLeft($attempt) - 50 * 60) < 5);
wp_set_current_user($user);
$_REQUEST['sesi'] = $attemptId;
$html = do_shortcode('[rl_ujian]');
$check('soal terkunci tidak ikut terkirim ke halaman', str_contains($html, 'Rahasia nomor 5') && ! str_contains($html, 'Rahasia nomor 6') && str_contains($html, 'Masih ada 5 soal lagi'));
$check('kunci isian tidak tercetak', ! str_contains($html, 'angka 1') && str_contains($html, 'Soal uji nomor 1'));
$id = static fn (int $n): int => (int) QuestionRepository::idByCode("UJI-OSN-{$n}");
$keyId = (int) QuestionRepository::find($id(3))->options[0]->id;
AttemptService::save($attempt, [
    ['soal' => $id(1), 'opsi' => null, 'ragu' => false, 'isian' => ' ANGKA 1'],
    ['soal' => $id(2), 'opsi' => null, 'ragu' => true, 'isian' => '99'],
    ['soal' => $id(3), 'opsi' => $keyId, 'ragu' => false, 'isian' => null],
    ['soal' => $id(4), 'opsi' => null, 'ragu' => false, 'isian' => '4'],
    ['soal' => $id(7), 'opsi' => null, 'ragu' => false, 'isian' => '7'],
]);
AttemptService::save($attempt, [['soal' => $id(4), 'opsi' => null, 'ragu' => false, 'isian' => '']]);
$answers = array_column(array_column(AttemptRepository::items($attemptId), 'answer'), null, 'position');
$check('jawaban salah tetap tersimpan, dan bisa dikosongkan', $answers[2]->response === '99' && $answers[2]->option_id === null && $answers[4]->answered_at === null);
$check('nomor pilihan tidak bisa dipakai menebak isian', $answers[3]->option_id === null && $answers[3]->answered_at === null);
$check('soal terkunci tidak bisa dijawab', $answers[7]->answered_at === null);
AttemptService::finish($attemptId);
$done = AttemptRepository::findOwned($attemptId, $user);
$scores = AttemptRepository::sectionScores($attemptId)[$field];
$check('nilai hanya dari bagian gratis', (int) $done->score === 1 && (int) $done->max_score === 5 && (int) $done->question_count === 5 && (int) $scores->answered === 2);
$check('ambang tidak dipakai untuk sebagian soal', $done->snapshot['sections'][0]['passing'] === null && $done->snapshot['total'] === 10);
$result = do_shortcode('[rl_hasil]');
$check('hasil tidak membocorkan soal terkunci', str_contains($result, 'Paket ini masih punya 5 soal lagi') && ! str_contains($result, 'Rahasia nomor 6'));
$check('soal paket tidak muncul di latihan gratis', PracticeCatalog::groups($level, $user) === [] && PracticeCatalog::groups($level) !== []);

$member = $student();
$upgrade = AttemptService::startExam($member, $examId);
Entitlements::grant($member, Tier::Premium, $level, 30, 'uji');
AttemptService::unlock(AttemptRepository::findOwned($upgrade, $member));
AttemptService::unlock(AttemptRepository::findOwned($upgrade, $member));
$unlocked = AttemptRepository::findOwned($upgrade, $member);
$check('menjadi member membuka lanjutannya dan menambah waktu satu kali', $unlocked->open_count === null && abs(AttemptService::secondsLeft($unlocked) - 100 * 60) < 5);
AttemptService::finish($upgrade);
$full = AttemptRepository::findOwned(AttemptService::startExam($member, $examId), $member);
$check('member langsung mengerjakan paket utuh', $full->open_count === null && (int) $full->question_count === 10);

WP_CLI::log('Latihan isian');
$practice = AttemptRepository::findOwned(AttemptService::startPractice($member, $field, null), $member);
$guess = $id(3);
AttemptService::check($practice, $guess, $keyId);
$check('memeriksa dengan nomor pilihan ditolak', AttemptRepository::answered((int) $practice->id, $guess) === null);
AttemptService::check($practice, $guess, 0, 'salah');
AttemptService::check($practice, $guess, 0, '3');
$locked = AttemptRepository::answered((int) $practice->id, $guess);
$check('jawaban isian pertama terkunci dan dinilai', $locked->response === 'salah' && $locked->is_correct === '0');

WP_CLI::log('Materi');
wp_set_current_user($admin);
$folder = get_temp_dir() . 'uji-materi-' . wp_generate_password(6, false);
wp_mkdir_p($folder);
$lesson = static fn (string $code, string $access): array => ['kode' => $code, 'judul' => "Materi {$code}", 'ringkasan' => '', 'kategori' => 'osn/osn-sma/informatika', 'urutan' => 1, 'akses' => $access, 'file' => "{$code}.html"];
$zipLessons = static function (array $rows, array $files) use ($csv, $folder): string {
    require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
    rename($csv(LessonImporter::COLUMNS, $rows), "{$folder}/materi.csv");
    $paths = ["{$folder}/materi.csv"];

    foreach ($files as $name => $contents) {
        file_put_contents($paths[] = "{$folder}/{$name}", $contents);
    }

    $zip = "{$folder}/materi.zip";
    file_exists($zip) && unlink($zip);
    new PclZip($zip)->create($paths, PCLZIP_OPT_REMOVE_ALL_PATH);

    return $zip;
};
$body = "<p>Bagian terbuka.</p>\n<!--more-->\n<h2>Lanjutan</h2>\n<pre>if (a &lt; b &amp;&amp; c)\n    kunci();</pre><script>x()</script>";
$check('satu baris salah membatalkan semuanya', count(LessonImporter::run($zipLessons([$lesson('UJI-M1', 'gratis'), $lesson('UJI-M2', 'premium')], ['UJI-M1.html' => $body]), false)['errors']) === 2);
$zip = $zipLessons([$lesson('UJI-M1', 'gratis'), $lesson('UJI-M2', 'member')], ['UJI-M1.html' => $body, 'UJI-M2.html' => '<p>Isi member.</p>']);
$check('dua materi masuk', LessonImporter::run($zip, false)['created'] === 2);
$check('impor ulang tidak menggandakan', LessonImporter::run($zip, false)['skipped'] === 2 && LessonImporter::run($zip, true)['updated'] === 2);
$posts = get_posts(['post_type' => Article::NAME, 'post_status' => 'any', 'meta_key' => LessonImporter::META_CODE, 'meta_value' => ['UJI-M1', 'UJI-M2'], 'meta_compare' => 'IN', 'orderby' => 'ID', 'order' => 'ASC']);
$check('masuk sebagai draf, skrip dibuang, kode utuh', array_unique(array_column($posts, 'post_status')) === ['draft']
    && str_contains($posts[0]->post_content, "a &lt; b &amp;&amp; c)\n    kunci();") && ! str_contains($posts[0]->post_content, '<script'));
array_walk($posts, static fn (WP_Post $post) => wp_publish_post($post));
$posts = array_map(get_post(...), array_column($posts, 'ID'));
$saved = get_option(Settings::OPTION);
delete_option(Settings::OPTION);
$rest = static fn (WP_Post $post): string => (string) wp_json_encode(rest_do_request(new WP_REST_Request('GET', "/wp/v2/rl_ilmu/{$post->ID}"))->get_data());
wp_set_current_user(0);
$check('bawaannya semua materi terbuka untuk pengunjung', str_contains($rest($posts[0]), 'kunci()') && str_contains($rest($posts[1]), 'Isi member')
    && ! LessonAccess::isLocked($posts[1]) && ! str_contains(LessonAccess::html($posts[0]), 'untuk member'));
wp_set_current_user($admin);
update_option(Settings::OPTION, ['lessons_open' => 0]);
$check('jenis akses terbaca', array_map(LessonAccess::kind(...), $posts) === ['sebagian', 'member']);
$check('daftar materi dikelompokkan per bidang', array_column(array_column(array_filter(Lessons::outline(Catalog::find($level)), static fn (array $group): bool => $group['lessons'] !== []), 'category'), 'id') === [$field]);
wp_set_current_user(0);
$partial = $rest($posts[0]);
$check('pengunjung hanya menerima bagian gratis', str_contains($partial, 'Bagian terbuka') && ! str_contains($partial, 'kunci()') && ! str_contains($partial, 'Lanjutan'));
$check('materi member tidak terkirim ke pengunjung', ! str_contains($rest($posts[1]), 'Isi member') && ! str_contains(get_the_excerpt($posts[1]), 'Isi member'));
wp_set_current_user($user);
$check('akun gratis tetap dibatasi', LessonAccess::isLocked($posts[0]) && LessonAccess::isLocked($posts[1]));
wp_set_current_user($member);
$check('member membaca sampai selesai', str_contains($rest($posts[0]), 'kunci()') && str_contains($rest($posts[1]), 'Isi member'));
wp_set_current_user($admin);
delete_option(Settings::OPTION);
$seeded = (array) get_option('rl_seeded_categories');
$skbId = wp_insert_post(['post_type' => Article::NAME, 'post_status' => 'publish', 'post_title' => 'Uji SKB', 'post_excerpt' => 'Ringkasan SKB.', 'post_content' => '<p>Isi rahasia SKB.</p>']);
wp_set_object_terms($skbId, [(int) $seeded['asn/cpns/skb']], CategoryTaxonomy::NAME);
$skb = $posts[] = get_post($skbId);
$readers = ['cpns' => $student(), 'lain' => $student(), 'pro' => $student()];
Entitlements::grant($readers['cpns'], Tier::Premium, (int) $seeded['asn/cpns'], 30, 'uji');
Entitlements::grant($readers['lain'], Tier::Premium, $level, 30, 'uji');
Entitlements::grant($readers['pro'], Tier::Pro, 0, 30, 'uji');
$reads = static function (int $reader) use ($rest, $skb): bool {
    wp_set_current_user($reader);

    return str_contains($rest($skb), 'Isi rahasia') && str_contains(LessonAccess::html($skb), 'Isi rahasia');
};
$leaks = static function (int $reader) use ($rest, $skb): bool {
    wp_set_current_user($reader);

    return str_contains($rest($skb) . LessonAccess::html($skb) . get_the_excerpt($skb), 'Isi rahasia');
};
$check('materi SKB tertutup untuk pengunjung, akun gratis, dan Premium ujian lain', ! $leaks(0) && ! $leaks($user) && ! $leaks($readers['lain']));
$check('materi SKB terbuka untuk Premium CPNS dan Pro', $reads($readers['cpns']) && $reads($readers['pro']));
wp_set_current_user(0);
$check('materi lain tetap terbuka untuk pengunjung', str_contains($rest($posts[0]), 'kunci()') && str_contains($rest($posts[1]), 'Isi member'));
$check('materi SKB tidak masuk peta situs', ! str_contains((string) wp_json_encode(wp_get_sitemap_providers()['posts']->get_url_list(1, Article::NAME)), get_permalink($skb)));
$wpdb->query($wpdb->prepare('UPDATE %i SET ends_at = %s WHERE user_id = %d', Table::Entitlements->name(), '2020-01-01 00:00:00', $readers['cpns']));
$check('materi SKB tertutup lagi setelah paket habis', ! $leaks($readers['cpns']));
// SKB per jabatan: materi lama dipindahkan sekali, tanpa mengubah status, dan tetap terkunci.
$bagian = static fn (int $id): array => wp_get_object_terms($id, CategoryTaxonomy::NAME, ['fields' => 'ids']);
$guru = array_map(intval(...), array_filter($seeded, static fn (string $key): bool => str_starts_with($key, 'asn/cpns/skb/guru'), ARRAY_FILTER_USE_KEY));
$check('kategori SKB guru lengkap', count($guru) === 33 && count(Catalog::childrenOf($guru['asn/cpns/skb/guru'])) === 27);
$check('jalur CSV mata pelajaran ditemukan', QuestionCsv::termIdFromPath('asn/cpns/skb/guru/matematika') === $guru['asn/cpns/skb/guru/matematika']);
$lama = [];
foreach (['TEO' => 'publish', 'ASE' => 'draft', 'KOM' => 'publish'] as $code => $status) {
    $lama[$code] = wp_insert_post(['post_type' => Article::NAME, 'post_status' => $status, 'post_title' => "Uji {$code}", 'post_content' => '<p>Isi rahasia guru.</p>', 'meta_input' => ['rl_lesson_code' => "MTR-SKB-GURU-{$code}"]]);
    $posts[] = get_post($lama[$code]);
    wp_set_object_terms($lama[$code], [$code === 'KOM' ? $guru['asn/cpns/skb/guru/fisika'] : (int) $seeded['asn/cpns/skb']], CategoryTaxonomy::NAME);
}
JobLessons::organize();
$check('materi guru pindah ke kelompoknya', $bagian($lama['TEO']) === [$guru['asn/cpns/skb/guru/pedagogik/teori-belajar']] && $bagian($lama['ASE']) === [$guru['asn/cpns/skb/guru/pedagogik/asesmen']]);
$check('status materi tidak berubah', get_post_status($lama['TEO']) === 'publish' && get_post_status($lama['ASE']) === 'draft');
$check('kategori pilihan admin tidak diganti', $bagian($lama['KOM']) === [$guru['asn/cpns/skb/guru/fisika']]);
$check('materi SKB lain tidak ikut pindah', $bagian($skbId) === [(int) $seeded['asn/cpns/skb']]);
wp_set_current_user(0);
$check('materi mata pelajaran ikut terkunci', LessonAccess::isLocked(get_post($lama['KOM'])) && ! str_contains($rest(get_post($lama['KOM'])), 'Isi rahasia'));
$halaman = JobLessons::page(Catalog::find($guru['asn/cpns/skb/guru/pedagogik']));
$check('pedagogik tampil dengan judul kelompok', in_array('Teori Belajar', array_column($halaman['groups'], 'title'), true));
$check('bidang selain SKB tidak memakai susunan jabatan', JobLessons::page(Catalog::find((int) $seeded['asn/cpns/twk'])) === null);
update_option(Settings::OPTION, ['skb_members' => 0]);
$check('aturan SKB bisa dimatikan', $leaks(0));
array_map(wp_delete_user(...), $readers);
wp_set_current_user($admin);
$saved === false ? delete_option(Settings::OPTION) : update_option(Settings::OPTION, $saved);

WP_CLI::log('Membersihkan');
array_walk($posts, static fn (WP_Post $post) => wp_delete_post($post->ID, true));
array_map(unlink(...), glob("{$folder}/*") ?: []);
rmdir($folder);
wp_delete_user($user);
wp_delete_user($member);
$in = implode(',', $ids);

foreach ([[Table::QuestionOptions, 'question_id'], [Table::QuestionRevisions, 'question_id'], [Table::Questions, 'id']] as [$table, $column]) {
    $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE %i IN ({$in})", $table->name(), $column));
}

$wpdb->delete(Table::Exams->name(), ['id' => $examId]);
$wpdb->delete(Table::ExamSections->name(), ['exam_id' => $examId]);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
