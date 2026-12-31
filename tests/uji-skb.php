<?php

/**
 * Uji paket soal dan materi SKB: draf per mata pelajaran, hak akses, dan pemisahannya dari SKD dan latihan singkat.
 * Jalankan: wp eval-file tests/uji-skb.php
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Front\Shortcodes;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImporter;
use RuangLulus\Core\Questions\QuestionRepository;

if (wp_get_environment_type() === 'production' && getenv('RL_UJI') !== 'ya') {
    WP_CLI::error('Situs ini bertipe production. Jalankan di situs uji, atau set RL_UJI=ya bila ini memang situs uji.');
}

global $wpdb;

$failures = 0;
$check = static function (string $label, bool $passed) use (&$failures): void {
    $failures += $passed ? 0 : 1;
    WP_CLI::log(($passed ? '  lulus  ' : '  GAGAL  ') . $label);
};
$fails = static function (callable $action): bool {
    try {
        $action();
    } catch (ExamError) {
        return true;
    }

    return false;
};
$student = static fn (): int => wp_insert_user([
    'user_login' => 'uji-skb-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT,
    'user_email' => wp_generate_password(8, false) . '@example.com',
]);
$admin = (int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0];
wp_set_current_user($admin);
$terms = (array) get_option('rl_seeded_categories');
[$civil, $physics, $math] = [(int) $terms['asn/cpns'], (int) $terms['asn/cpns/skb/guru/fisika'], (int) $terms['asn/cpns/skb/guru/matematika']];

WP_CLI::log('Draf per mata pelajaran');
$drafts = array_column(array_filter(ExamRepository::all(), static fn (object $exam): bool => str_starts_with($exam->packet, 'skb-guru-')), null, 'packet');
$draft = $drafts['skb-guru-fisika-01'];
$check('26 draf, tanpa pedagogik', count($drafts) === 26 && ! isset($drafts['skb-guru-pedagogik-01']));
$check('penanda terpanjang utuh', isset($drafts['skb-guru-koding-dan-kecerdasan-artifisial-01']));
$check('100 soal, 90 menit, Premium, tanpa ambang dan tanpa soal gratis', (int) $draft->question_total === 100 && (int) $draft->duration_minutes === 90 && (int) $draft->min_tier === Tier::Premium->value
    && (int) $draft->free_questions === 0 && $draft->sections[0]->passing_score === null && (int) $draft->sections[0]->term_id === $physics && $draft->shuffle_questions === '1');

WP_CLI::log('Soal dan hak akses');
$columns = QuestionCsv::columns();
$file = wp_tempnam('uji.csv');
$stream = fopen($file, 'wb');
fputcsv($stream, $columns, ',', '"', '');

foreach (range(1, 4) as $n) {
    $row = [
        'kode' => "UJI-SKB-{$n}", 'paket' => 'uji-skb-guru-koding-dan-kecerdasan-artifisial-01', 'kategori' => 'asn/cpns/skb/guru/fisika', 'topik' => 'Asesmen pembelajaran', 'indikator' => 'Uji', 'level' => 'advanced',
        'pertanyaan' => "Kasus guru nomor {$n}", 'opsi_a' => 'Ya', 'opsi_b' => 'Tidak', 'skor_a' => 5, 'skor_b' => 0, 'pembahasan' => 'Uji', 'tahun_acuan' => 2026, 'sumber_nama' => 'Uji',
    ];
    fputcsv($stream, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), $columns), ',', '"', '');
}

fclose($stream);
$check('empat soal masuk lewat CSV', QuestionImporter::run($file, false, false)['created'] === 4);
$packet = 'uji-skb-guru-koding-dan-kecerdasan-artifisial-01';
$ids = QuestionRepository::ids(['packet' => $packet]);
$check('penanda panjang tersimpan utuh', count($ids) === 4);
$wpdb->query($wpdb->prepare("UPDATE %i SET status = 'published' WHERE packet = %s", Table::Questions->name(), $packet));
$examId = ExamRepository::save([
    'term_id' => $physics, 'title' => 'Uji SKB Guru Fisika Paket 9', 'description' => '', 'duration_minutes' => 90, 'slug' => 'uji-skb', 'status' => 'draft',
    'packet' => $packet, 'min_tier' => Tier::Premium->value,
], [['term_id' => $physics, 'question_count' => 4, 'passing_score' => null]]);
[$free, $premium, $other, $pro] = [$student(), $student(), $student(), $student()];
Entitlements::grant($premium, Tier::Premium, $civil, 30, 'uji');
Entitlements::grant($other, Tier::Premium, (int) $terms['osn/osn-sma'], 30, 'uji');
Entitlements::grant($pro, Tier::Pro, 0, 30, 'uji');

wp_set_current_user(0);
$check('draf tidak terlihat pengunjung', Shortcodes::exams($physics) === '');
$check('soal tidak bocor ke latihan sebelum simulasinya terbit', PracticeCatalog::groups((int) $terms['asn/cpns/skb'], $free) === []);
$wpdb->update(Table::Exams->name(), ['status' => 'published'], ['id' => $examId]);
$html = Shortcodes::exams($physics);
$check('paket tampil di halaman mata pelajarannya', str_contains($html, 'Paket 9') && str_contains($html, 'Buka dengan Premium') && str_contains($html, '/langganan/'));
$check('halaman mata pelajaran lain tidak memuatnya', Shortcodes::exams($math) === '');
$check('halaman SKB memuat semua paket SKB', str_contains(Shortcodes::exams((int) $terms['asn/cpns/skb']), 'Paket 9'));
$notes = static fn (int $userId): array => array_column(CivilGuide::menu($userId), 'note', 'title');
$check('menu CPNS menghitung paket SKB yang terbuka sesuai langganan', ! str_contains($notes($free)['SKB'], 'terbuka')
    && str_contains($notes($premium)['SKB'], 'terbuka') && str_contains($notes($pro)['SKB'], 'terbuka') && ! str_contains($notes($other)['SKB'], 'terbuka'));
$check('tidak tercampur paket SKD di halaman CPNS dan Simulasi', ! str_contains(Shortcodes::exams($civil), 'Uji SKB Guru') && ! str_contains(Shortcodes::exams(), 'Uji SKB Guru'));
$check('halaman Simulasi menautkan mata pelajarannya', str_contains(Shortcodes::exams(), Catalog::find($physics)->url . '#paket'));
$check('jumlah paket SKD tidak berubah', ExamRepository::packetsByExam(Tier::Pro)['CPNS']['total'] === 55 && ExamRepository::packetsByExam(Tier::Premium)['CPNS']['total'] === 30);
$check('akun gratis dan Premium ujian lain ditolak server', $fails(static fn () => AttemptService::startExam($free, $examId)) && $fails(static fn () => AttemptService::startExam($other, $examId)));

$attempt = AttemptRepository::findOwned(AttemptService::startExam($premium, $examId), $premium);
$check('Premium CPNS mengerjakan 90 menit', (int) $attempt->question_count === 4 && abs(AttemptService::secondsLeft($attempt) - 90 * 60) < 5);
$check('Pro ikut terbuka', AttemptService::startExam($pro, $examId) > 0);
wp_set_current_user($premium);
$_REQUEST['sesi'] = $attempt->id;
$check('materi pokok tampil di samping nama mata pelajaran', str_contains(do_shortcode('[rl_ujian]'), 'Asesmen pembelajaran'));
$question = QuestionRepository::find($ids[0]);
AttemptService::save($attempt, [['soal' => (int) $question->id, 'opsi' => (int) $question->options[0]->id, 'ragu' => false]]);
AttemptService::finish((int) $attempt->id);
$done = AttemptRepository::findOwned((int) $attempt->id, $premium);
$check('benar 5, kosong 0', (int) $done->score === 5 && (int) $done->max_score === 20);
$check('hasil mengarah kembali ke materi', str_contains(do_shortcode('[rl_hasil]'), Catalog::find($physics)->url . '#materi'));

WP_CLI::log('Jabatan selain guru');
$ranger = Catalog::find((int) ($terms['asn/cpns/skb/polisi-kehutanan-pemula'] ?? 0));
$check('Polisi Kehutanan Pemula menjadi jabatan SKB dan bukan guru', $ranger !== null && JobLessons::includes($ranger) && ! JobLessons::isTeacher($ranger) && JobLessons::isTeacher(Catalog::find($physics)));
$check('judul halamannya menyebut jabatan', JobLessons::heading($ranger) === 'Materi SKB Polisi Kehutanan Pemula');
$added = [
    'pengaman-pemasyarakatan-pemula' => 'Pengaman Pemasyarakatan Pemula',
    'statistisi-ahli-pertama' => 'Statistisi Ahli Pertama',
    'pengolah-data-dan-informasi' => 'Pengolah Data dan Informasi',
    'analis-hak-asasi-manusia-ahli-pertama' => 'Analis Hak Asasi Manusia Ahli Pertama',
    'penyuluh-pertanian-ahli-pertama' => 'Penyuluh Pertanian Ahli Pertama',
    'dosen-asisten-ahli' => 'Dosen Asisten Ahli',
    'auditor-ahli-pertama' => 'Auditor Ahli Pertama',
    'penelaah-teknis-kebijakan' => 'Penelaah Teknis Kebijakan',
];
$check('delapan jabatan versi 0.18.0 terpasang dengan nama dan alamat yang benar', array_all($added, static function (string $name, string $slug) use ($terms): bool {
    $job = Catalog::find((int) ($terms["asn/cpns/skb/{$slug}"] ?? 0));

    return $job !== null && ! JobLessons::isTeacher($job) && JobLessons::heading($job) === "Materi SKB {$name}" && (string) term_description($job->id) !== '';
}));
$existing = count(Lessons::under($ranger)['lessons']);
$lessonId = wp_insert_post(['post_type' => Article::NAME, 'post_status' => 'publish', 'post_title' => 'Uji materi Polhut', 'post_content' => 'Uji', 'post_excerpt' => 'Uji']);
wp_set_object_terms($lessonId, [$ranger->id], CategoryTaxonomy::NAME);
$page = JobLessons::page($ranger);
$check('materinya tampil tanpa bagian dan dihitung per jabatan', $page['choices'] === [] && $page['total'] === $existing + 1 && in_array($lessonId, array_column($page['lessons'], 'ID'), true));
$html = View::render('materi-jabatan', $page);
$check('halamannya tanpa menu Pengantar dan memuat pilihan jabatan', ! str_contains($html, '<strong>Pengantar</strong>') && str_contains($html, 'aria-label="Jabatan"'));
wp_set_current_user(0);
$check('pengunjung melihat judul, isinya terkunci', str_contains($html = View::render('materi-jabatan', $page), 'Uji materi Polhut') && str_contains($html, "{$page['total']} materi SKB Polisi Kehutanan Pemula"));
$check('jabatan lain disebut di kartu paket', str_contains(View::render('pilihan-paket'), 'Materi SKB ' . JobLessons::jobSummary(array_column(JobLessons::otherJobs(), 'name')) . ' bila memilih CPNS'));
$check('lebih dari tiga jabatan diringkas', JobLessons::jobSummary(['A', 'B', 'C']) === 'A, B, dan C' && JobLessons::jobSummary(['A', 'B', 'C', 'D']) === 'A dan 3 jabatan lain');
wp_set_current_user($premium);
wp_delete_post($lessonId, true);

WP_CLI::log('Terpisah dari latihan singkat');
$check('tidak ada latihan singkat SKB, juga untuk Pro', $fails(static fn () => AttemptService::startPractice($pro, $physics, null)) && PracticeCatalog::groups((int) $terms['asn/cpns/skb'], $pro) === []);
$check('latihan CPNS tidak mengambil soal SKB', (static function () use ($pro, $civil, $ids): bool {
    try {
        $practice = AttemptService::startPractice($pro, $civil, null);
    } catch (ExamError) {
        return true;
    }

    return array_intersect($ids, array_map(static fn (array $item): int => (int) $item['question']->id, AttemptRepository::items($practice))) === [];
})());

WP_CLI::log('Membersihkan');
wp_set_current_user($admin);

foreach ([$free, $premium, $other, $pro] as $userId) {
    foreach ($wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE user_id = %d', Table::Attempts->name(), $userId)) as $attemptId) {
        $wpdb->delete(Table::AttemptAnswers->name(), ['attempt_id' => $attemptId]);
        $wpdb->delete(Table::Attempts->name(), ['id' => $attemptId]);
    }

    $wpdb->delete(Table::Entitlements->name(), ['user_id' => $userId]);
    wp_delete_user($userId);
}

$in = implode(',', $ids);

foreach ([[Table::QuestionOptions, 'question_id'], [Table::QuestionRevisions, 'question_id'], [Table::Questions, 'id']] as [$table, $column]) {
    $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE %i IN ({$in})", $table->name(), $column));
}

$wpdb->delete(Table::Exams->name(), ['id' => $examId]);
$wpdb->delete(Table::ExamSections->name(), ['exam_id' => $examId]);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
