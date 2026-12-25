<?php

/**
 * Pengujian perkembangan, soal tersimpan, jalur belajar, dan laporan. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-belajar.php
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
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Learning\Analytics;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Learning\LearningPath;
use RuangLulus\Core\Learning\MasteryLevel;
use RuangLulus\Core\Learning\QuestionPool;
use RuangLulus\Core\Learning\ReportMail;
use RuangLulus\Core\Learning\StudyReport;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImporter;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Support\Settings;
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
$rejects = static function (callable $task): bool {
    try {
        $task();
    } catch (ExamError) {
        return true;
    }

    return false;
};
$student = static fn (): int => wp_insert_user([
    'user_login' => 'uji-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT,
    'display_name' => 'Siswa Uji', 'user_email' => wp_generate_password(8, false) . '@example.com',
]);
wp_set_current_user((int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0]);

// Ruang > ujian > dua subtes, masing-masing dua materi.
$term = static fn (string $slug, int $parent = 0): int => wp_insert_term("Uji {$slug}", CategoryTaxonomy::NAME, ['slug' => $slug, 'parent' => $parent])['term_id'];
$room = $term('bl-ruang');
$examTerm = $term('bl-ujian', $room);
$topics = [];

foreach (['a', 'b'] as $subtest) {
    $parent = $term("bl-{$subtest}", $examTerm);

    foreach (['1', '2'] as $number) {
        $topics["{$subtest}{$number}"] = $term("bl-{$subtest}{$number}", $parent);
    }
}

Catalog::forget();
$rows = [];

foreach (array_keys($topics) as $topic) {
    foreach (range(1, 16) as $n) {
        $rows[] = [
            'kode' => strtoupper("BL-{$topic}-{$n}"), 'kategori' => "bl-ruang/bl-ujian/bl-{$topic[0]}/bl-{$topic}", 'topik' => "Materi {$topic}", 'indikator' => 'Uji',
            'level' => $n > 8 ? 'intermediate' : 'beginner', 'pertanyaan' => "Pertanyaan {$topic} {$n}", 'opsi_a' => 'Satu', 'opsi_b' => 'Dua', 'opsi_c' => 'Tiga',
            'skor_a' => 0, 'skor_b' => 5, 'skor_c' => 0, 'pembahasan' => 'Uraian uji', 'tahun_acuan' => 2026, 'sumber_nama' => 'Sumber uji',
            'sumber_url' => 'https://example.com/', 'status' => 'published', 'paket' => $n === 16 ? 'bl-pro' : '',
        ];
    }
}

$file = wp_tempnam('uji.csv');
$stream = fopen($file, 'wb');
fputcsv($stream, QuestionCsv::columns(), ',', '"', '');
array_walk($rows, static fn (array $row) => fputcsv($stream, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), QuestionCsv::columns()), ',', '"', ''));
fclose($stream);
$imported = QuestionImporter::run($file, false, false);
$imported['errors'] === [] || WP_CLI::error(implode("\n", array_map(strval(...), $imported['errors'])));
$wpdb->query("UPDATE {$wpdb->prefix}rl_questions SET status = 'published' WHERE code LIKE 'BL-%'");

/** Mengerjakan semua soal di sesi ini. $isRight menentukan benar atau salahnya dari nama materi. */
$work = static function (int $attemptId, int $userId, callable $isRight): void {
    $attempt = AttemptRepository::findOwned($attemptId, $userId);

    foreach (AttemptRepository::items($attemptId) as ['question' => $question]) {
        $option = array_find($question->options, static fn (object $option): bool => ((int) $option->weight === 5) === $isRight($question->topic));

        $attempt->exam_id === null
            ? AttemptService::check($attempt, (int) $question->id, (int) $option->id)
            : AttemptService::save($attempt, [['soal' => (int) $question->id, 'opsi' => (int) $option->id, 'ragu' => false]]);
    }

    AttemptService::finish($attemptId);
};
$make = static function (array $data, array $sections): int {
    $id = ExamRepository::save($data, $sections);
    ExamRepository::setStatus($id, ExamStatus::Published);

    return $id;
};
$sections = array_map(static fn (int $termId): array => ['term_id' => $termId, 'question_count' => 4, 'passing_score' => null], array_values($topics));
$base = ['term_id' => $examTerm, 'duration_minutes' => 30, 'shuffle_questions' => 0, 'shuffle_options' => 1, 'reference_year' => 2026];
$exam = $make($base + ['title' => 'Simulasi uji belajar', 'slug' => 'bl-simulasi', 'min_tier' => Tier::Free->value], $sections);
$proExam = $make($base + ['title' => 'Simulasi Pro uji belajar', 'slug' => 'bl-simulasi-pro', 'min_tier' => Tier::Pro->value, 'packet' => 'bl-pro'], array_map(static fn (array $section): array => ['question_count' => 1] + $section, $sections));
$category = Catalog::find($examTerm);

WP_CLI::log('Kumpulan soal');
$free = $student();
$pro = $student();
Entitlements::grant($pro, Tier::Pro, 0, 30, 'uji');
$reserved = QuestionRepository::idByCode('BL-A1-16');
$ids = static fn (int $userId): array => array_map(static fn (object $row): int => (int) $row->id, QuestionPool::rows($userId, $examTerm));
$check('soal paket Pro tidak masuk latihan akun gratis', ! in_array($reserved, $ids($free), true) && in_array($reserved, $ids($pro), true));
$spread = QuestionPool::spread($pro, $examTerm, 20);
$perTopic = array_count_values(array_column(QuestionRepository::findMany($spread), 'topic'));
$check('tes awal mewakili semua materi sama rata', count($spread) === 20 && array_unique(array_values($perTopic)) === [5]);

WP_CLI::log('Tes awal dan jalur belajar');
$check('jalur belajar hanya untuk Pro', ! LearningPath::isOpen($free, $examTerm) && LearningPath::isOpen($pro, $examTerm));
$path = LearningPath::for($pro, $category);
$check('sebelum tes awal belum ada materi fokus', $path['pretest'] === null && $path['focus'] === [] && ! $path['isReady']);
$pretest = LearningPath::startPretest($pro, $examTerm);
$check('tes awal yang belum selesai dilanjutkan', LearningPath::startPretest($pro, $examTerm) === $pretest);
$practice = AttemptService::startPractice($pro, $topics['a1'], Level::Beginner);
$check('latihan biasa tidak melanjutkan tes awal', $practice !== $pretest);
$check('latihan tingkat lain tidak melanjutkan latihan ini', AttemptService::startPractice($pro, $topics['a1'], Level::Intermediate) !== $practice);
// Kuat di a1, lemah di materi lain, paling lemah di b2.
$work($pretest, $pro, static fn (string $topic): bool => $topic === 'Materi a1');
$path = LearningPath::for($pro, $category);
$names = array_map(static fn (array $item): string => $item['category']->slug, $path['focus']);
sort($names);
$check('fokus berisi tiga materi terlemah', $names === ['bl-a2', 'bl-b1', 'bl-b2'] && $path['focus'][0]['before'] === 0);
$check('tingkat tanpa soal dilewati', array_column($path['focus'][0]['drills'], 'level') === [Level::Beginner, Level::Intermediate]);
$again = LearningPath::for($pro, $category);
$check('materi fokus tidak berubah saat halaman dibuka lagi', array_column(array_column($again['focus'], 'category'), 'id') === array_column(array_column($path['focus'], 'category'), 'id'));

$focusId = $path['focus'][0]['category']->id;
sleep(1);
$work(AttemptService::startPractice($pro, $focusId, Level::Beginner), $pro, static fn (): bool => true);
$drill = LearningPath::for($pro, $category)['focus'][0]['drills'];
$check('latihan selesai setelah skornya cukup, tingkat berikutnya belum', $drill[0]['isDone'] && ! $drill[1]['isDone']);
$work(AttemptService::startPractice($pro, $focusId, Level::Intermediate), $pro, static fn (): bool => true);
$path = LearningPath::for($pro, $category);
$check('materi fokus selesai setelah semua tingkat selesai', $path['focus'][0]['isDone'] && $path['focus'][0]['now'] === 100);
LearningPath::nextRound($pro, $category);
$check('putaran baru menunggu simulasi', LearningPath::for($pro, $category)['round'] === 1);
$work(AttemptService::startExam($pro, (int) $path['simulation']['next']->id), $pro, static fn (string $topic): bool => $topic !== 'Materi b2');
$path = LearningPath::for($pro, $category);
$check('simulasi membuka evaluasi', $path['isReady'] && $path['simulation']['done'] !== null);
$check('paket yang belum dikerjakan disarankan berikutnya', (int) $path['simulation']['next']->id !== (int) $wpdb->get_var($wpdb->prepare('SELECT exam_id FROM %i WHERE id = %d', Table::Attempts->name(), $path['simulation']['done']->id)));
sleep(1);
LearningPath::nextRound($pro, $category);
$path = LearningPath::for($pro, $category);
$check('putaran berikutnya dimulai dari materi terlemah yang baru', $path['round'] === 2 && $path['focus'][0]['category']->slug === 'bl-b2' && ! $path['isReady']);
LearningPath::markRead($pro, 123456);
$check('tanda baca tersimpan', in_array(123456, (array) get_user_meta($pro, 'rl_read_lessons', true), true));

WP_CLI::log('Perkembangan');
$answers = AnswerHistory::latest($pro, $examTerm);
$check('setiap soal dihitung sekali', count($answers) === count(array_unique(array_column($answers, 'question_id'))));
$mastery = Analytics::mastery($answers);
$check('penguasaan dikelompokkan per subtes, yang terlemah di atas', array_column(array_column($mastery, 'category'), 'slug') === ['bl-a', 'bl-b'] && $mastery[1]['topics'][0]['category']->slug === 'bl-b2');
$check('data sedikit tidak disimpulkan', MasteryLevel::of(0, 4) === MasteryLevel::Unknown && MasteryLevel::of(80, 5) === MasteryLevel::Strong && MasteryLevel::of(49, 5) === MasteryLevel::Weak);
$check('kesalahan terbanyak disebut lebih dulu', Analytics::mistakes($answers)[0]['name'] === 'Materi b2');
$wrong = array_column(array_filter($answers, static fn (object $answer): bool => ! $answer->is_right), 'question_id');
$repeat = AttemptService::startSet($pro, StudyKind::Mistakes, $examTerm, 20, static fn (int $size): array => array_slice($wrong, 0, $size));
$work($repeat, $pro, static fn (): bool => true);
$check('soal yang diperbaiki tidak dihitung salah lagi', array_filter(AnswerHistory::latest($pro, $examTerm), static fn (object $answer): bool => ! $answer->is_right) === []);
// Simulasi dengan jarak antarjawaban yang diketahui: 30 detik, dengan satu jeda sejam yang tidak dihitung.
$timed = (int) $path['simulation']['done']?->id ?: (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM %i WHERE user_id = %d AND exam_id IS NOT NULL', Table::Attempts->name(), $pro));
$wpdb->query($wpdb->prepare('UPDATE %i a INNER JOIN %i t ON t.id = a.attempt_id SET a.answered_at = t.started_at + INTERVAL (a.position * 30 + IF(a.position > 2, 3600, 0)) SECOND WHERE t.id = %d', Table::AttemptAnswers->name(), Table::Attempts->name(), $timed));
$pace = Analytics::pace($pro, $examTerm);
$check('waktu per soal mengabaikan jeda panjang', $pace['sections'] !== [] && array_unique(array_column($pace['sections'], 'seconds')) === [30] && $pace['allowed'] > 0);
$check('hari ini dihitung sebagai hari belajar', AnswerHistory::streak($pro) === 1 && AnswerHistory::streak($free) === 0);

WP_CLI::log('Soal tersimpan');
update_option(Settings::OPTION, ['free_bookmarks' => 2] + Settings::all());
$unseen = QuestionRepository::idByCode('BL-B1-1');
$check('soal yang belum pernah dikerjakan ditolak', $rejects(static fn () => Bookmarks::save($free, $unseen)));
$running = AttemptService::startExam($free, $exam);
$mine = array_map(static fn (array $item): int => (int) $item['question']->id, AttemptRepository::items($running));
Bookmarks::save($free, $mine[0]);
Bookmarks::save($free, $mine[0]);
$check('soal simulasi yang berjalan bisa disimpan, tetapi kuncinya tetap tertutup', Bookmarks::count($free) === 1 && Bookmarks::revealed($free, [$mine[0]]) === []);
Bookmarks::save($free, $mine[1]);
$check('akun gratis berhenti di batasnya', $rejects(static fn () => Bookmarks::save($free, $mine[2])));
AttemptService::finish($running);
$check('kunci terbuka setelah simulasi selesai', Bookmarks::revealed($free, $mine) !== [] && count(Bookmarks::revealed($free, [$mine[0]])) === 1);
Bookmarks::remove($free, $mine[1]);
Bookmarks::save($free, $mine[2]);
$check('menghapus membuka tempat baru', Bookmarks::ids($free, $examTerm) === Bookmarks::ids($free) && Bookmarks::count($free) === 2);
$proIds = array_slice(array_column(AnswerHistory::latest($pro, $examTerm), 'question_id'), 0, 5);
array_walk($proIds, static fn (int $id) => Bookmarks::save($pro, $id));
$check('Pro menyimpan melewati batas gratis', Bookmarks::count($pro) === 5);

WP_CLI::log('Halaman');
$view = static function (int $userId, string $shortcode) use ($category): string {
    wp_set_current_user($userId);
    $_GET['ujian'] = $category->slug;

    return do_shortcode("[{$shortcode}]");
};
$work(AttemptService::startPractice($free, $topics['a1'], null), $free, static fn (): bool => false);
$check('akun gratis melihat subtes tanpa rincian materi', str_contains($html = $view($free, 'rl_perkembangan'), 'Uji bl-a') && ! str_contains($html, 'Uji bl-a1') && ! str_contains($html, 'perbaiki_salah'));
$check('Pro melihat rincian materi', str_contains($view($pro, 'rl_perkembangan'), 'Uji bl-a1'));
$check('akun gratis tidak mendapat jalur dan laporan', ! str_contains($view($free, 'rl_jalur'), 'rl-tahap') && ! str_contains($view($free, 'rl_laporan'), 'class="rl-laporan"'));
$check('Pro mendapat jalur dan laporan', str_contains($view($pro, 'rl_jalur'), 'rl-tahap') && str_contains($view($pro, 'rl_laporan'), 'class="rl-laporan"'));
$saved = $view($free, 'rl_tersimpan');
$check('halaman soal tersimpan memuat pembahasan yang sudah terbuka', str_contains($saved, 'Uraian uji') && ! str_contains($saved, 'Jawabanmu'));

WP_CLI::log('Laporan');
$report = StudyReport::for($pro, StudyReport::weekStart());
$check('laporan pekan ini menghitung semua jawaban', $report['now']['answered'] > 40 && count($report['days']) === 7 && array_column($report['exams'], 'exam')[0]->id === $examTerm);
$check('pekan lalu masih kosong', StudyReport::for($pro, StudyReport::weekStart(1))['now']['answered'] === 0);
$check('periode ditulis dalam bahasa Indonesia', preg_match('/^\d+( \p{L}+)? sampai \d+ \p{L}+ \d{4}$/u', StudyReport::period($report)) === 1);
$mails = [];
add_filter('pre_wp_mail', static function ($done, array $mail) use (&$mails): bool {
    $mails[] = $mail;

    return true;
}, 10, 2);
ReportMail::toggle($pro, true);
$check('laporan tidak dikirim di pekan saat dinyalakan', ReportMail::send() === 0);
update_user_meta($pro, 'rl_weekly_report_sent', '2020-01-06');
$owner = get_userdata($pro)->user_email;
$check('laporan dikirim sekali kepada member Pro', ReportMail::send() === 1 && ReportMail::send() === 0 && $mails[0]['to'] === $owner);
Entitlements::revoke((int) Entitlements::activeFor($pro)[0]->id, $pro);
update_user_meta($pro, 'rl_weekly_report_sent', '2020-01-06');
$check('laporan berhenti setelah Pro berakhir', ReportMail::send() === 0);

wp_set_current_user(1);
require_once ABSPATH . 'wp-admin/includes/user.php';

foreach ([$free, $pro] as $userId) {
    wp_delete_user($userId);
}

$check('menghapus akun menghapus soal tersimpan', Bookmarks::count($free) + Bookmarks::count($pro) === 0);
$codes = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}rl_questions WHERE code LIKE 'BL-%'");
$in = implode(',', array_map(intval(...), $codes));
$wpdb->query("DELETE FROM {$wpdb->prefix}rl_question_options WHERE question_id IN ({$in})");
$wpdb->query("DELETE FROM {$wpdb->prefix}rl_question_revisions WHERE question_id IN ({$in})");
$wpdb->query("DELETE FROM {$wpdb->prefix}rl_questions WHERE id IN ({$in})");

foreach ([$exam, $proExam] as $id) {
    $wpdb->delete(Table::ExamSections->name(), ['exam_id' => $id]);
    $wpdb->delete(Table::Exams->name(), ['id' => $id]);
}

foreach (array_reverse([$room, $examTerm, ...array_map(static fn (string $slug): int => (int) get_term_by('slug', $slug, CategoryTaxonomy::NAME)->term_id, ['bl-a', 'bl-b']), ...array_values($topics)]) as $termId) {
    wp_delete_term($termId, CategoryTaxonomy::NAME);
}

update_option(Settings::OPTION, ['free_bookmarks' => 10] + Settings::all());
$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
