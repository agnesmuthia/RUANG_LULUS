<?php

/**
 * Pengujian bank soal, simulasi, dan latihan. Jalankan HANYA di situs uji, karena membuat dan menghapus data:
 *
 *     wp eval-file tests/uji-ujian.php
 *
 * Soalnya buatan dan tidak bermakna. Jangan memasukkan soal asli ke repositori publik ini.
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\SubscriberGroup;
use RuangLulus\Core\Access\Subscribers;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Exams\QuickTry;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\Material;
use RuangLulus\Core\Questions\QuestionImporter;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionWorkflow;
use RuangLulus\Core\Questions\SvgSanitizer;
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
$admin = (int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0];
$student = static fn (): int => wp_insert_user([
    'user_login' => 'uji-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT,
    'user_email' => wp_generate_password(8, false) . '@example.com',
]);
$csv = static function (array $rows): string {
    $file = wp_tempnam('uji.csv');
    $stream = fopen($file, 'wb');
    fputcsv($stream, QuestionCsv::columns(), ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($stream, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), QuestionCsv::columns()), ',', '"', '');
    }

    fclose($stream);

    return $file;
};
$row = static fn (string $code, string $subtest, array $changes = []): array => $changes + [
    'kode' => $code, 'kategori' => $subtest, 'topik' => 'Materi uji', 'indikator' => 'Indikator uji', 'level' => 'beginner',
    'pertanyaan' => "Pertanyaan {$code}", 'opsi_a' => 'Satu', 'opsi_b' => 'Dua', 'opsi_c' => 'Tiga',
    'skor_a' => 0, 'skor_b' => 5, 'skor_c' => 0, 'pembahasan' => 'Uraian uji', 'tahun_acuan' => 2026,
    'sumber_nama' => 'Sumber uji', 'sumber_url' => 'https://example.com/', 'status' => 'published',
];
wp_set_current_user($admin);

WP_CLI::log('Impor');
$parent = wp_insert_term('Ujian Uji', CategoryTaxonomy::NAME, ['slug' => 'ujian-uji'])['term_id'];
$single = wp_insert_term('Subtes Uji A', CategoryTaxonomy::NAME, ['slug' => 'uji-a', 'parent' => $parent])['term_id'];
$weighted = wp_insert_term('Subtes Uji B', CategoryTaxonomy::NAME, ['slug' => 'uji-b', 'parent' => $parent])['term_id'];
$rows = [
    ...array_map(static fn (int $n): array => $row("UJI-A-{$n}", 'ujian-uji/uji-a', $n > 12 ? ['level' => 'expert'] : []), range(1, 14)),
    ...array_map(static fn (int $n): array => $row("UJI-B-{$n}", 'ujian-uji/uji-b', ['skor_a' => 1, 'skor_b' => 5, 'skor_c' => 3]), range(1, 4)),
];
$broken = QuestionImporter::run($csv([...$rows, $row('UJI-X', 'tidak/ada'), $row('UJI-A-1', 'ujian-uji/uji-a')]), false, false);
$check('satu baris salah membatalkan semuanya', count($broken['errors']) === 2 && QuestionRepository::idByCode('UJI-A-1') === 0);
$result = QuestionImporter::run($csv($rows), false, false);
$check('18 soal masuk', $result['created'] === 18 && $result['errors'] === []);
$ids = QuestionRepository::ids(['term_id' => $parent]);
$first = QuestionRepository::idByCode('UJI-A-1');
$check('status terbit di file diabaikan, masuk sebagai menunggu tinjauan', QuestionRepository::find($first)->status === 'in_review');
$check('satu kunci menjadi pilihan ganda biasa, beberapa skor menjadi berbobot', QuestionRepository::find($first)->type === 'single'
    && QuestionRepository::find(QuestionRepository::idByCode('UJI-B-1'))->type === 'weighted');
$check('impor ulang melewati kode yang sama', QuestionImporter::run($csv($rows), false, false)['skipped'] === 18);
$check('ekspor bisa diimpor kembali tanpa perubahan', (static function () use ($ids): bool {
    $file = wp_tempnam('ekspor.csv');
    file_put_contents($file, QuestionCsv::export($ids));

    return QuestionImporter::run($file, false, true)['errors'] === [] && count(QuestionRepository::revisions($ids[0])) === 1;
})());
$svg = (string) SvgSanitizer::clean('<svg xmlns="http://www.w3.org/2000/svg" onload="x()"><script>x()</script><a href="javascript:x()"><rect width="9" height="9" onclick="x()"/></a></svg>');
$check('skrip di dalam SVG dibuang', ! preg_match('/script|onload|onclick|javascript/i', $svg));

$table = '<table><tr><th>Tahun</th></tr><tr><td>2026</td></tr></table>';
$check('tabel data di soal dipertahankan', QuestionHtml::display("Data.{$table}<script>x()</script>") === "Data.{$table}");

WP_CLI::log('Alur editorial');
$check('soal belum diverifikasi tidak bisa terbit', QuestionWorkflow::move($first, QuestionStatus::Published) !== '');
$editor = wp_insert_user(['user_login' => 'uji-penulis', 'user_pass' => wp_generate_password(), 'role' => Roles::QUESTION_MANAGER, 'user_email' => 'uji-penulis@example.com']);
wp_set_current_user($editor);
$check('Question Manager tidak bisa memverifikasi', QuestionWorkflow::move($first, QuestionStatus::Verified) !== '');
wp_set_current_user($admin);

foreach ($ids as $id) {
    QuestionWorkflow::move($id, QuestionStatus::Verified);
    QuestionWorkflow::move($id, QuestionStatus::Published);
}

$check('verifikasi lalu terbit', QuestionRepository::find($first)->status === 'published' && (int) QuestionRepository::find($first)->verified_by === $admin);

WP_CLI::log('Simulasi');
$sections = [
    ['term_id' => $single, 'question_count' => 3, 'passing_score' => 10],
    ['term_id' => $weighted, 'question_count' => 2, 'passing_score' => null],
];
$exam = ['term_id' => $parent, 'title' => 'Simulasi uji', 'description' => '', 'duration_minutes' => 30, 'slug' => 'simulasi-uji', 'status' => 'draft'];
$examId = ExamRepository::save($exam, $sections);
$user = $student();
$other = $student();
$check('siswa tidak bisa membuka draf', $rejects(static fn () => AttemptService::startExam($user, $examId)));
$preview = AttemptService::startExam($admin, $examId);
AttemptService::finish($preview);
$check('percobaan draf tidak masuk riwayat', ! in_array((string) $preview, array_column(StudentStats::recentAttempts($admin), 'id'), true));
$short = ExamRepository::save([...$exam, 'slug' => 'uji-kurang'], [['term_id' => $weighted, 'question_count' => 9, 'passing_score' => null]]);
$check('kekurangan soal terdeteksi', count(ExamRepository::shortages(ExamRepository::find($short), [QuestionStatus::Published])) === 1);
ExamRepository::save([...$exam, 'status' => 'published'], $sections, $examId);

$attemptId = AttemptService::startExam($user, $examId);
$check('memulai lagi melanjutkan sesi yang sama', AttemptService::startExam($user, $examId) === $attemptId);
$check('siswa lain tidak bisa membuka sesi ini', AttemptRepository::findOwned($attemptId, $other) === null);
$items = AttemptRepository::items($attemptId);
$check('lima soal sesuai urutan subtes', array_map(static fn (array $item): int => (int) $item['answer']->section_term_id, $items) === [$single, $single, $single, $weighted, $weighted]);
// $items dibaca lewat referensi karena isinya diganti pada bagian latihan.
$option = static function (int $index, int $weight) use (&$items): int {
    return (int) array_find($items[$index]['question']->options, static fn (object $option): bool => (int) $option->weight === $weight)->id;
};
$answer = static function (int $index, ?int $optionId, bool $doubt = false) use (&$items): array {
    return ['soal' => (int) $items[$index]['question']->id, 'opsi' => $optionId, 'ragu' => $doubt];
};
$attempt = AttemptRepository::findOwned($attemptId, $user);
AttemptService::save($attempt, [$answer(0, $option(0, 0)), $answer(1, $option(1, 5), true), $answer(2, $option(2, 5)), $answer(3, $option(3, 3))]);
AttemptService::save($attempt, [$answer(0, $option(0, 5)), $answer(2, null)]);
AttemptService::save($attempt, [$answer(4, $option(3, 5))]);
$saved = array_column(array_column(AttemptRepository::items($attemptId), 'answer'), 'option_id');
$check('jawaban bisa diubah dan dikosongkan', (int) $saved[0] === $option(0, 5) && $saved[2] === null);
$check('pilihan milik soal lain ditolak', $saved[4] === null);
$check('kunci simulasi tidak bisa diintip lewat periksa', $rejects(static fn () => AttemptService::check($attempt, $answer(0, null)['soal'], $option(0, 5))));
AttemptService::finish($attemptId);
AttemptService::finish($attemptId);
$done = AttemptRepository::findOwned($attemptId, $user);
$scores = AttemptRepository::sectionScores($attemptId);
$check('nilai per subtes: 10 dari 15 dan 3 dari 10', (int) $scores[$single]->score === 10 && (int) $scores[$single]->max_score === 15
    && (int) $scores[$weighted]->score === 3 && (int) $scores[$weighted]->max_score === 10 && (int) $done->score === 13);
$check('soal berbobot tidak dihitung benar atau salah', (int) $scores[$weighted]->graded === 0 && StudentStats::totals($user)['correct_percent'] === 67);
$check('jawaban setelah dikumpulkan ditolak', $rejects(static fn () => AttemptService::save($done, [$answer(0, null)])));
$check('jatah simulasi gratis habis', $rejects(static fn () => AttemptService::startExam($user, $examId)));

QuestionWorkflow::save([...(array) QuestionRepository::find($first), 'body' => 'Isi diubah', 'options' => array_map(
    static fn (object $row): array => ['body' => $row->body, 'image_id' => null, 'weight' => (int) $row->weight],
    QuestionRepository::find($first)->options,
)], $first);
$check('mengubah soal terbit menariknya untuk ditinjau ulang', QuestionRepository::find($first)->status === 'in_review');

Entitlements::grant($user, Tier::Premium, $parent, 30, 'uji');
$premium = AttemptService::startExam($user, $examId);
$check('Premium tidak dibatasi jatah mingguan', $premium > $attemptId);
$seen = array_column(array_column($items, 'question'), 'id');
$fresh = array_filter(AttemptRepository::items($premium), static fn (array $item): bool => (int) $item['answer']->section_term_id === $single);
$check('soal yang belum pernah dilihat didahulukan', array_intersect(array_column(array_column($fresh, 'question'), 'id'), $seen) === []);
$wpdb->update(Table::Attempts->name(), ['deadline_at' => Time::now('-1 minute')], ['id' => $premium]);
$check('jawaban setelah waktu habis ditolak', $rejects(static fn () => AttemptService::save(AttemptRepository::findOwned($premium, $user), [])));
AttemptService::finishOverdue();
$check('sesi lewat waktu dinilai otomatis', AttemptRepository::findOwned($premium, $user)->status === 'submitted');

WP_CLI::log('Latihan');
$check('soal Ahli tertutup untuk akun gratis', $rejects(static fn () => AttemptService::startPractice($other, $single, Level::Expert)));
$check('soal Ahli terbuka untuk Premium', AttemptService::startPractice($user, $single, Level::Expert) > 0);
$practice = AttemptService::startPractice($other, $single, null);
$items = AttemptRepository::items($practice);
$check('sepuluh soal, tanpa tingkat Premium', count($items) === 10 && ! in_array('expert', array_column(array_column($items, 'question'), 'level'), true));
$attempt = AttemptRepository::findOwned($practice, $other);
$questionId = $answer(0, null)['soal'];
AttemptService::check($attempt, $questionId, $option(0, 0));
AttemptService::check($attempt, $questionId, $option(0, 5));
$check('jawaban pertama terkunci', (int) AttemptRepository::answered($practice, $questionId)->option_id === $option(0, 0));
$settings = (array) get_option(Settings::OPTION, []);
update_option(Settings::OPTION, ['free_daily_questions' => 1] + $settings);
$check('kuota harian diperiksa server', FreePlan::practiceLeft($other, Tier::Free) === 0
    && $rejects(static fn () => AttemptService::check($attempt, $answer(1, null)['soal'], $option(1, 5))));
update_option(Settings::OPTION, $settings);
$groups = PracticeCatalog::groups($parent);
$check('daftar latihan hanya berisi soal terbit', array_sum(array_column($groups, 'total')) === 17);

$sample = (object) ['term_id' => $single, 'topic' => 'Deret angka'];
$check('materi soal ditulis tanpa pengulangan', Material::label($sample, $single) === 'Deret angka'
    && Material::label($sample, $parent) === get_term($single)->name . ', Deret angka'
    && Material::label((object) ['term_id' => $single, 'topic' => 'Kelompok: ' . get_term($single)->name], $parent) === 'Kelompok: ' . get_term($single)->name
    && Material::label((object) ['term_id' => $single, 'topic' => ''], $parent) === get_term($single)->name);

WP_CLI::log('Paket');
$paid = QuestionRepository::idByCode('UJI-A-2');
$rowPaid = $row('UJI-A-2', 'ujian-uji/uji-a', ['paket' => 'uji-premium']);
QuestionImporter::run($csv([$rowPaid]), false, true);
$check('memindahkan paket tidak menarik soal terbit', QuestionRepository::find($paid)->packet === 'uji-premium' && QuestionRepository::find($paid)->status === 'published');
$paidExam = ExamRepository::save([...$exam, 'slug' => 'uji-premium', 'status' => 'published', 'packet' => 'uji-premium', 'min_tier' => Tier::Premium->value],
    [['term_id' => $single, 'question_count' => 1, 'passing_score' => null]]);
$check('paket Premium ditolak untuk akun gratis', $rejects(static fn () => AttemptService::startExam($other, $paidExam)));
$check('paket Premium hanya berisi soalnya sendiri', array_column(array_column(AttemptRepository::items(AttemptService::startExam($user, $paidExam)), 'question'), 'code') === ['UJI-A-2']);
$check('kekurangan dihitung per paket', count(ExamRepository::shortages((object) ['packet' => 'uji-premium', 'sections' => [(object) ['term_id' => $single, 'question_count' => 2]]], [QuestionStatus::Published])) === 1);
$check('paket terkunci ditawarkan hanya kepada akun gratis', count(ExamRepository::lockedFor($parent, Tier::Free, [$single])) === 1 && ExamRepository::lockedFor($parent, Tier::Premium, [$single]) === []);
$proExam = ExamRepository::save([...$exam, 'slug' => 'uji-pro', 'status' => 'published', 'packet' => 'uji-pro', 'min_tier' => Tier::Pro->value],
    [['term_id' => $single, 'question_count' => 1, 'passing_score' => null]]);
$offers = array_map(static fn (Tier $tier): array => array_column(ExamRepository::nextLockedFor($parent, $tier, [$single]), 'packet'), Tier::cases());
$check('tawaran mengikuti tingkat berikutnya', $offers === [['uji-premium'], ['uji-pro'], []]);
$check('paket Pro ditolak untuk Premium', $rejects(static fn () => AttemptService::startExam($user, $proExam)));
$wpdb->update(Table::Exams->name(), ['status' => 'archived'], ['id' => $proExam]);
Entitlements::grant($user, Tier::Premium, $parent, 60, 'uji');
Entitlements::grant($user, Tier::Pro, 0, 5, 'uji');
$access = Entitlements::activeFor($user);
$check('masa aktif diringkas per ujian', array_map(static fn (object $row): array => [(int) $row->tier, (int) $row->term_id], $access) === [[2, 0], [1, $parent]]
    && strtotime($access[1]->ends_at) - strtotime($access[1]->starts_at) === 60 * DAY_IN_SECONDS);
Entitlements::revoke((int) $access[0]->id, $user);
$wpdb->insert(Table::Entitlements->name(), ['user_id' => $other, 'tier' => 1, 'term_id' => $parent, 'origin' => 'uji',
    'starts_at' => Time::now('-40 days'), 'ends_at' => Time::now('-10 days'), 'created_at' => Time::now('-40 days')]);
$check('akses yang habis tidak aktif, tetapi diingatkan', Entitlements::activeFor($other) === [] && (int) Entitlements::lastEndedFor($other)->term_id === $parent
    && Entitlements::lastEndedFor($user) === null);
$check('akun kembali ke Gratis begitu masa paket habis', MembershipAccess::tierFor($other, $parent) === Tier::Free && MembershipAccess::displayTier($other) === Tier::Free);
$in = static fn (int $id): array => array_map(static fn (SubscriberGroup $group): bool => in_array($id, Subscribers::ids($group), true), SubscriberGroup::cases());
$check('pelanggan dikelompokkan untuk admin', $in($user) === [true, false, false, false] && $in($other) === [false, false, false, true]);
$ending = $student();
Entitlements::grant($ending, Tier::Premium, $parent, 3, 'uji');
$check('paket yang akan habis terpantau', $in($ending) === [true, false, true, false]);
Entitlements::grant($ending, Tier::Premium, $parent, 60, 'uji');
$check('paket yang diperpanjang tidak lagi ditandai akan habis', $in($ending) === [true, false, false, false]);
Entitlements::grant($ending, Tier::Pro, 0, 90, 'uji');
$check('siswa dengan dua paket dihitung sekali pada tingkat tertingginya', $in($ending) === [false, true, false, false]);
Entitlements::grant($admin, Tier::Pro, 0, 3, 'uji');
$check('akun tim tidak dihitung sebagai pelanggan', $in($admin) === [false, false, false, false]);
$wpdb->delete(Table::Entitlements->name(), ['user_id' => $admin, 'origin' => 'uji']);
wp_delete_user($ending);
$check('soal Premium tidak dihitung di latihan gratis', array_sum(array_column(PracticeCatalog::groups($parent, $other), 'total')) === 16
    && array_sum(array_column(PracticeCatalog::groups($parent, $user), 'total')) === 17);
AttemptService::finish($practice);
$leaks = 0;

foreach (range(1, 5) as $ignored) {
    $session = AttemptService::startPractice($other, $single, null);
    $leaks += (int) in_array('UJI-A-2', array_column(array_column(AttemptRepository::items($session), 'question'), 'code'), true);
    AttemptService::finish($session);
}

$check('soal Premium tidak bocor ke latihan gratis', $leaks === 0);

WP_CLI::log('Simulasi singkat dan nomor paket');
$titled = static fn (int ...$numbers): array => array_map(static fn (int $number): object => (object) ['title' => "Coba Paket {$number}"], $numbers);
$check('nomor paket diringkas dengan benar', ExamRepository::packageRange($titled(10, 2, 3, 4, 5, 6, 7, 8, 9)) === 'Paket 2 sampai 10'
    && ExamRepository::packageRange($titled(2, 5)) === 'Paket 2 dan 5' && ExamRepository::packageRange($titled(2, 3, 5)) === 'Paket 2, 3, dan 5');
$packages = $wpdb->get_results($wpdb->prepare("SELECT packet, min_tier FROM %i WHERE packet LIKE 'cpns-__' ORDER BY packet", Table::Exams->name()), OBJECT_K);
$check('55 paket CPNS: 1 gratis, Premium sampai 30, Pro sampai 55', array_count_values(array_column($packages, 'min_tier')) === ['0' => 1, '1' => 29, '2' => 25]
    && $packages['cpns-30']->min_tier === '1' && $packages['cpns-31']->min_tier === '2');
$contract = array_filter(ExamRepository::all(), static fn (object $exam): bool => str_starts_with($exam->packet, 'pppk-'));
$check('35 paket PPPK: 1 gratis, Premium sampai 18, Pro sampai 35', array_count_values(array_column($contract, 'min_tier')) == [0 => 1, 1 => 17, 2 => 17]);
$check('tidak ada nama paket PPPK yang kembar', count(array_unique(array_column($contract, 'title'))) === 35 && in_array('Simulasi PPPK Umum Paket 1', array_column($contract, 'title'), true));
$check('40 menit untuk 45 dari 110 soal', QuickTry::minutes((object) ['duration_minutes' => 100, 'sections' => [(object) ['question_count' => 110]]], 45) === 40);
wp_set_current_user(0);
$check('paket member tidak pernah menjadi simulasi singkat', QuickTry::examFor($parent) === null);
$wpdb->update(Table::Exams->name(), ['min_tier' => Tier::Free->value], ['id' => $paidExam]);
$merging = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE term_id = %d AND status = 'published' LIMIT 1", Table::Questions->name(), $weighted));
$wpdb->update(Table::Questions->name(), ['packet' => 'uji-gabung'], ['id' => $merging]);
$secondExam = ExamRepository::save([...$exam, 'slug' => 'uji-gabung', 'title' => 'Uji Gabung Paket 1', 'status' => 'published', 'packet' => 'uji-gabung', 'min_tier' => Tier::Free->value],
    [['term_id' => $weighted, 'question_count' => 1, 'passing_score' => null]]);
$merged = array_column(QuickTry::sections(QuickTry::examFor($parent)), 'questions', 'id');
$check('paket gratis per mata uji digabung menjadi satu simulasi singkat', count($merged) === 2 && (int) $merged[$weighted][0]->id === $merging && count($merged[$single]) === 1);
$wpdb->update(Table::Exams->name(), ['status' => 'draft'], ['id' => $secondExam]);
$check('paket gratis yang masih draf tidak ikut digabung', count(QuickTry::sections(QuickTry::examFor($parent))) === 1);
$wpdb->update(Table::Questions->name(), ['packet' => ''], ['id' => $merging]);
$quick = QuickTry::examFor($parent);
$quickIds = array_merge(...array_map(static fn (array $section): array => array_column($section['questions'], 'id'), QuickTry::sections($quick)));
$ask = static function (array $answers) use ($parent): WP_REST_Response {
    $request = new WP_REST_Request('POST', "/ruang-lulus/v1/coba/{$parent}");
    $request->set_header('Content-Type', 'application/json');
    $request->set_body(wp_json_encode(['jawaban' => $answers]));

    return rest_do_request($request);
};
$foreign = (int) array_values(array_diff($ids, $quickIds))[0];
$reply = $ask([['soal' => $foreign, 'opsi' => 1], ['soal' => (int) $quickIds[0], 'opsi' => 999999]])->get_data();
$check('simulasi singkat hanya membuka soalnya sendiri', array_keys($reply['soal']) === array_map(intval(...), $quickIds));
$check('pilihan yang bukan milik soalnya dianggap kosong', array_sum(array_column($reply['nilai'], 'poin')) === 0 && array_sum(array_column($reply['nilai'], 'dijawab')) === 0);
$best = QuestionRepository::find((int) $quickIds[0]);
$right = (int) array_find($best->options, static fn (object $option): bool => (int) $option->weight === max(array_map(intval(...), array_column($best->options, 'weight'))))->id;
$reply = $ask([['soal' => (int) $best->id, 'opsi' => $right]])->get_data();
$check('jawaban terbaik mendapat poin penuh', array_sum(array_column($reply['nilai'], 'poin')) === $reply['soal'][(int) $best->id]['terbaik']);
$wpdb->update(Table::Exams->name(), ['status' => 'draft'], ['id' => $paidExam]);
$check('simulasi singkat dari paket draf tertutup untuk pengunjung', $ask([])->get_status() === 404);

$statusOf = static fn (int $id): string => (string) get_term_meta($id, CategoryTaxonomy::META_STATUS, true);
array_map(static fn (int $id) => update_term_meta($id, CategoryTaxonomy::META_STATUS, 'disiapkan'), [$parent, $single]);
Catalog::forget();
ExamRepository::setStatus($paidExam, ExamStatus::Draft);
$check('kategori tetap disiapkan selama simulasinya draf', $statusOf($parent) === 'disiapkan');
ExamRepository::setStatus($paidExam, ExamStatus::Published);
$check('menerbitkan simulasi membuka ujian dan bidangnya', $statusOf($parent) === 'dibuka' && $statusOf($single) === 'dibuka');
update_term_meta($single, CategoryTaxonomy::META_STATUS, 'disembunyikan');
Catalog::forget();
ExamRepository::setStatus($paidExam, ExamStatus::Published);
$check('kategori yang disembunyikan admin tidak dibuka', $statusOf($single) === 'disembunyikan');
update_term_meta($single, CategoryTaxonomy::META_STATUS, 'dibuka');
Catalog::forget();
ExamRepository::setStatus($paidExam, ExamStatus::Draft);

WP_CLI::log('Soal diganti saat sesi berjalan');
wp_set_current_user($admin);
$session = AttemptService::startExam($admin, $examId);
$wpdb->update(Table::Attempts->name(), ['started_at' => Time::now('-1 minute')], ['id' => $session]);
$old = AttemptRepository::items($session)[0]['question'];
$oldBest = (int) array_find($old->options, static fn (object $row): bool => (int) $row->weight === 5)->id;
$wpdb->update(Table::QuestionRevisions->name(), ['created_at' => Time::now('-2 minutes')], ['question_id' => $old->id]);
$now = QuestionRepository::find((int) $old->id);
$weights = [0, 0, 0, 0, 0];
$weights[(array_search($oldBest, array_map(intval(...), array_column($now->options, 'id')), true) + 1) % count($now->options)] = 5;
QuestionWorkflow::save([...(array) $now, 'body' => 'Soal pengganti', 'options' => array_map(
    static fn (object $row, int $index): array => ['body' => $row->body, 'image_id' => null, 'weight' => $weights[$index]],
    $now->options,
    array_keys($now->options),
)], (int) $old->id);
AttemptService::save(AttemptRepository::findOwned($session, $admin), [['soal' => (int) $old->id, 'opsi' => $oldBest, 'ragu' => false]]);
AttemptService::finish($session);
$item = AttemptRepository::items($session)[0];
$check('sesi lama tetap menampilkan soal lama', $item['question']->body === $old->body && QuestionRepository::find((int) $old->id)->body === 'Soal pengganti');
$check('sesi lama dinilai dengan kunci lama', (int) $item['answer']->score === 5 && (int) $item['answer']->is_correct === 1);
$wpdb->delete(Table::AttemptAnswers->name(), ['attempt_id' => $session]);
$wpdb->delete(Table::Attempts->name(), ['id' => $session]);

WP_CLI::log('Data pribadi');
$export = apply_filters('wp_privacy_personal_data_exporters', [])['ruang-lulus']['callback'](get_userdata($user)->user_email, 1);
$groups = array_column($export['data'], 'group_id');
$check('ekspor data pribadi memuat riwayat ujian dan membership', in_array('ruang-lulus-latihan', $groups, true) && in_array('ruang-lulus-akses', $groups, true));

WP_CLI::log('Membersihkan');
wp_delete_user($user);
$check('menghapus siswa ikut menghapus pengerjaannya', (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d', Table::Attempts->name(), $user)) === 0);
wp_delete_user($other);
wp_delete_user($editor);
$in = implode(',', $ids);
$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE question_id IN ({$in})", Table::QuestionOptions->name()));
$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE question_id IN ({$in})", Table::QuestionRevisions->name()));
$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE id IN ({$in})", Table::Questions->name()));
$wpdb->delete(Table::AttemptAnswers->name(), ['attempt_id' => $preview]);
$wpdb->delete(Table::Attempts->name(), ['id' => $preview]);

foreach ([$examId, $short, $paidExam] as $id) {
    $wpdb->delete(Table::Exams->name(), ['id' => $id]);
    $wpdb->delete(Table::ExamSections->name(), ['exam_id' => $id]);
}

foreach ([$single, $weighted, $parent] as $id) {
    wp_delete_term($id, CategoryTaxonomy::NAME);
}

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
