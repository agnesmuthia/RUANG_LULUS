<?php

/**
 * Pengujian XP, lencana, tantangan, avatar, dan papan peringkat. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-pencapaian.php
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImporter;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Rewards\Badge;
use RuangLulus\Core\Rewards\Badges;
use RuangLulus\Core\Rewards\Challenge;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Rewards\Leaderboard;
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
$room = $term('pc-ruang');
$examTerm = $term('pc-ujian', $room);
$topics = [];

foreach (['a', 'b'] as $subtest) {
    $parent = $term("pc-{$subtest}", $examTerm);

    foreach (['1', '2'] as $number) {
        $topics["{$subtest}{$number}"] = $term("pc-{$subtest}{$number}", $parent);
    }
}

Catalog::forget();
$rows = [];

foreach (array_keys($topics) as $topic) {
    foreach (range(1, 16) as $n) {
        $rows[] = [
            'kode' => strtoupper("PC-{$topic}-{$n}"), 'kategori' => "pc-ruang/pc-ujian/pc-{$topic[0]}/pc-{$topic}", 'topik' => "Materi {$topic}", 'indikator' => 'Uji',
            'level' => match (true) { $n > 14 => 'expert', $n > 12 => 'advanced', $n > 8 => 'intermediate', default => 'beginner' }, 'pertanyaan' => "Pertanyaan {$topic} {$n}", 'opsi_a' => 'Satu', 'opsi_b' => 'Dua', 'opsi_c' => 'Tiga',
            'skor_a' => 0, 'skor_b' => 5, 'skor_c' => 0, 'pembahasan' => 'Uraian uji', 'tahun_acuan' => 2026, 'sumber_nama' => 'Sumber uji',
            'sumber_url' => 'https://example.com/', 'status' => 'published', 'paket' => $n === 16 ? 'pc-pro' : '',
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
$wpdb->query("UPDATE {$wpdb->prefix}rl_questions SET status = 'published' WHERE code LIKE 'PC-%'");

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
$category = Catalog::find($examTerm);
$right = static fn (): bool => true;
$wrong = static fn (): bool => false;
$ids = static fn (int $attemptId): array => array_map(static fn (array $item): int => (int) $item['question']->id, AttemptRepository::items($attemptId));
$shift = static function (int $attemptId, string $interval) use ($wpdb): void {
    $wpdb->query("UPDATE {$wpdb->prefix}rl_attempts SET started_at = started_at - INTERVAL {$interval}, submitted_at = submitted_at - INTERVAL {$interval} WHERE id = {$attemptId}");
    $wpdb->query("UPDATE {$wpdb->prefix}rl_attempt_answers SET answered_at = answered_at - INTERVAL {$interval} WHERE attempt_id = {$attemptId}");
    $wpdb->query("UPDATE {$wpdb->prefix}rl_experience SET earned_at = earned_at - INTERVAL {$interval} WHERE attempt_id = {$attemptId}");
};

WP_CLI::log('XP dan level');
$free = $student();
$pro = $student();
Entitlements::grant($pro, Tier::Pro, 0, 30, 'uji');
$check('level dimulai dari 1 dan naik di 100, 300, 600', array_map(static fn (int $xp): int => Experience::level($xp)['level'], [0, 99, 100, 299, 300, 600]) === [1, 1, 2, 2, 3, 4]);
$first = AttemptService::startSet($pro, StudyKind::Pretest, $examTerm, 10, static fn (int $size): array => array_map(intval(...), $wpdb->get_col("SELECT id FROM {$wpdb->prefix}rl_questions WHERE code LIKE 'PC-A1-%' ORDER BY id LIMIT {$size}")));
$set = $ids($first);
$work($first, $pro, $right);
$check('soal baru yang tepat bernilai 12 XP', Experience::ofAttempt($first) === 120 && Experience::total($pro) === 120);
AttemptService::finish($first);
Experience::sync($pro);
$check('mengumpulkan dua kali tidak menambah XP', Experience::total($pro) === 120);
$repeat = static fn (): int => AttemptService::startSet($pro, StudyKind::Mistakes, $examTerm, 10, static fn (): array => $set);
$work($again = $repeat(), $pro, $right);
$check('mengulang soal di hari yang sama tidak menambah XP', Experience::ofAttempt($again) === 0);
$shift($first, '3 DAY');
$shift($again, '2 DAY');
$work($later = $repeat(), $pro, $right);
$check('mengulang setelah sehari bernilai 2 XP per soal', Experience::ofAttempt($later) === 20);
$work($bad = AttemptService::startPractice($free, $topics['b1'], null), $free, $wrong);
$check('soal baru yang belum tepat tetap bernilai 2 XP', Experience::ofAttempt($bad) === 2 * count($ids($bad)));

$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE user_id = %d', Table::Experience->name(), $pro));
$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE user_id = %d', Table::Badges->name(), $pro));
Experience::sync($pro);
// Sesi kedua sekarang berjarak sehari dari sesi pertama, jadi ikut bernilai 20.
$check('latihan dari sebelum fitur ini ada ikut dihitung', Experience::total($pro) === 160);

WP_CLI::log('Simulasi');
$exam = ExamRepository::save(
    ['term_id' => $examTerm, 'duration_minutes' => 30, 'shuffle_questions' => 0, 'shuffle_options' => 1, 'reference_year' => 2026, 'title' => 'Simulasi uji pencapaian', 'slug' => 'pc-simulasi', 'min_tier' => Tier::Free->value],
    [['term_id' => $topics['a2'], 'question_count' => 5, 'passing_score' => 15]],
);
ExamRepository::setStatus($exam, ExamStatus::Published);
$empty = AttemptService::startExam($pro, $exam);
AttemptService::finish($empty);
$check('simulasi kosong tidak mendapat XP dan tidak membuka lencana', Experience::ofAttempt($empty) === 0 && ! isset(Badges::owned($pro)[Badge::FirstExam->value]));
$work($sim = AttemptService::startExam($pro, $exam), $pro, $right);
$check('simulasi penuh mendapat bonus 50 XP', Experience::ofAttempt($sim) === 5 * 12 + 50);
$owned = Badges::owned($pro);
$check('lencana simulasi pertama dan lewat ambang terbuka', isset($owned[Badge::FirstExam->value], $owned[Badge::Passed->value], $owned[Badge::FirstStep->value]) && ! isset($owned[Badge::Hundred->value]));
$check('lencana baru disebut di halaman hasilnya', in_array(Badge::Passed, Badges::openedBy(AttemptRepository::findOwned($sim, $pro)), true) && Badges::openedBy(AttemptRepository::findOwned($first, $pro)) === []);
$check('hari beruntun terpanjang tidak hilang setelah terputus', AnswerHistory::longestStreak($pro) === 2);
$progress = Badges::progress($pro);
$check('lencana yang didapat tampil lebih dulu', $progress[0]['earned_at'] !== null && end($progress)['earned_at'] === null && count($progress) === count(Badge::cases()));

WP_CLI::log('Tantangan');
$left = FreePlan::practiceLeft($free, Tier::Free);
$daily = Challenge::start($free, StudyKind::Daily, $category);
$check('tantangan harian berisi 5 soal', count($ids($daily)) === 5);
$check('tantangan yang belum selesai dilanjutkan', Challenge::start($free, StudyKind::Daily, $category) === $daily);
$other = $student();
$twin = Challenge::start($other, StudyKind::Daily, $category);
$same = [$ids($daily), $ids($twin)];
array_walk($same, sort(...));
$check('soalnya sama untuk akun gratis lain', $same[0] === $same[1]);
$work($daily, $free, $right);
$check('tantangan tidak memotong kuota harian', FreePlan::practiceLeft($free, Tier::Free) === $left);
$check('tantangan hanya sekali per hari', $rejects(static fn () => Challenge::start($free, StudyKind::Daily, $category)));
$check('bonus tantangan harian 20 XP', Experience::ofAttempt($daily) >= 20);
$shift($daily, '1 DAY');
$check('besoknya bisa dikerjakan lagi', Challenge::start($free, StudyKind::Daily, $category) !== $daily);
$levels = static fn (int $attemptId): array => array_unique(array_map(static fn (array $item): string => $item['question']->level, AttemptRepository::items($attemptId)));
$check('tantangan khusus ditolak untuk akun gratis', $rejects(static fn () => Challenge::start($free, StudyKind::Special, $category)));
$check('tantangan khusus berisi soal tingkat atas', array_diff($levels(Challenge::start($pro, StudyKind::Special, $category)), ['advanced', 'expert']) === []);
$check('soal tingkat atas tidak masuk tantangan akun gratis', array_diff($levels(Challenge::start($free, StudyKind::Weekly, $category)), ['beginner', 'intermediate']) === []);
$check('jenis latihan lain tidak bisa disamarkan sebagai tantangan', $rejects(static fn () => Challenge::start($free, StudyKind::Pretest, $category)));
update_option(Settings::OPTION, ['free_daily_questions' => 1] + Settings::all());
$check('kuota latihan biasa tetap berlaku', $rejects(static fn () => AttemptService::startPractice($other, $topics['a1'], null)) === false && $rejects(static function () use ($other, $topics, $work): void {
    $work(AttemptService::startPractice($other, $topics['a1'], null), $other, static fn (): bool => true);
    AttemptService::startPractice($other, $topics['a2'], null);
}));

WP_CLI::log('Avatar dan papan peringkat');
Avatar::choose($free, 'kucing');
$check('avatar awal bisa dipilih', Avatar::of($free) === 'kucing');
$check('avatar yang levelnya belum cukup ditolak', $rejects(static fn () => Avatar::choose($free, 'cenderawasih')) && $rejects(static fn () => Avatar::choose($free, '../kucing')) && Avatar::of($free) === 'kucing');
$check('setiap avatar punya gambar', array_all(Avatar::all(), static fn (array $item): bool => is_file(RL_CORE_DIR . "/assets/avatar/{$item['slug']}.svg")));
$find = static fn (int $userId, array $rows): ?object => array_find($rows, static fn (object $row): bool => $row->user_id === $userId);
$check('tidak ikut berarti tidak tampil', $find($pro, Leaderboard::week()) === null);
Leaderboard::join($free);
Leaderboard::join($pro);
$row = $find($pro, Leaderboard::week(limit: 1000));
$check('papan memakai nama samaran, tanpa nama asli', $row !== null && $row->alias === Leaderboard::alias($pro) && ! str_contains((string) wp_json_encode($row), 'Siswa Uji'));
$check('XP papan hanya dari pekan ini', $row->points === Experience::since($pro, Time::startOfWeek()));
$check('papan Pro hanya berisi member Pro', $find($pro, Leaderboard::week(Tier::Pro, limit: 1000)) !== null && $find($free, Leaderboard::week(Tier::Pro, limit: 1000)) === null);
Leaderboard::setHidden($pro, true);
$check('member yang disembunyikan hanya terlihat admin', $find($pro, Leaderboard::week(limit: 1000)) === null && $find($pro, Leaderboard::week(withHidden: true, limit: 1000))->is_hidden);
Leaderboard::leave($free);
$check('berhenti ikut langsung hilang dari papan', $find($free, Leaderboard::week(limit: 1000)) === null);
$check('tim tidak ikut papan', ! Leaderboard::canJoin(get_current_user_id()) && Leaderboard::canJoin($free));

require_once ABSPATH . 'wp-admin/includes/user.php';
Registration::delete($pro);
$rest = static fn (Table $table): int => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d', $table->name(), $pro));
$check('XP dan lencana ikut terhapus bersama akun', $rest(Table::Experience) === 0 && $rest(Table::Badges) === 0);

WP_CLI::log('');
$failures === 0 ? WP_CLI::success('Semua pengujian pencapaian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
