<?php

/**
 * Pengujian bentuk soal: pilihan ganda kompleks, benar/salah per pernyataan, rekaman, dan nilai minus. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-bentuk.php
 */

use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamRepository;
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
$admin = (int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0];
wp_set_current_user($admin);
$columns = QuestionCsv::columns();
$csv = static function (array $rows) use ($columns): string {
    $stream = fopen('php://temp', 'r+b');
    fputcsv($stream, $columns, ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($stream, array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), $columns), ',', '"', '');
    }

    rewind($stream);

    return (string) stream_get_contents($stream);
};
$import = static function (array $rows, array $files = []) use ($csv): array {
    require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
    $zip = wp_tempnam('uji.zip');
    unlink($zip);
    new PclZip($zip)->create(array_map(
        static fn (string $name, string $contents): array => [PCLZIP_ATT_FILE_NAME => $name, PCLZIP_ATT_FILE_CONTENT => $contents],
        ['soal.csv', ...array_keys($files)],
        [$csv($rows), ...array_values($files)],
    ));

    return QuestionImporter::run($zip, true, true);
};
$row = static fn (int $n, string $type, array $changes = []): array => $changes + [
    'kode' => "UJI-BTK-{$n}", 'paket' => 'uji-bentuk', 'kategori' => 'osn/osn-sma/informatika', 'topik' => 'Uji', 'indikator' => 'Uji', 'level' => 'beginner',
    'tipe' => $type, 'pertanyaan' => "Soal bentuk {$n}", 'opsi_a' => 'Satu', 'opsi_b' => 'Dua', 'opsi_c' => 'Tiga', 'skor_a' => 4, 'skor_b' => 0, 'skor_c' => 4,
    'pembahasan' => 'Uraian uji', 'tahun_acuan' => 2026, 'sumber_nama' => 'Uji',
];
$sound = 'ID3' . "\x03\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x00" . str_repeat("\0", 413), 20);

WP_CLI::log('Impor');
$has = static fn (array $result, string $text): bool => array_any($result['errors'], static fn (string $error): bool => str_contains($error, $text));
$check('skor berbeda ditolak', $has($import([$row(1, 'kompleks', ['skor_c' => 3])]), 'skor yang sama'));
$check('kompleks dengan satu kunci ditolak', $has($import([$row(1, 'kompleks', ['skor_c' => 0])]), 'sedikitnya dua'));
$check('benar/salah tanpa pernyataan benar ditolak', $has($import([$row(1, 'benar_salah', ['skor_a' => 0, 'skor_c' => 0])]), 'Belum ada kunci'));
$check('rekaman yang tidak ada ditolak', $has($import([$row(1, 'pilihan', ['skor_c' => 0, 'audio' => 'tidak-ada.mp3'])]), 'tidak-ada.mp3 tidak ada'));
$check('file palsu berakhiran mp3 ditolak', $has($import([$row(1, 'pilihan', ['skor_c' => 0, 'audio' => 'palsu.mp3'])], ['palsu.mp3' => '<?php echo 1;']), 'bukan rekaman'));
$rows = [
    $row(1, 'kompleks'), $row(2, 'benar_salah'), $row(3, 'kompleks'), $row(4, 'benar_salah'),
    $row(5, '', ['skor_c' => 0, 'audio' => 'uji-rekaman.mp3']), $row(6, 'pilihan', ['skor_c' => 0, 'audio' => 'uji-rekaman.mp3']),
];
$check('enam soal dan rekamannya masuk', $import($rows, ['uji-rekaman.mp3' => $sound])['created'] === 6);
$q = static fn (int $n): object => QuestionRepository::find(QuestionRepository::idByCode("UJI-BTK-{$n}"));
$check('bentuk tersimpan', [$q(1)->type, $q(2)->type, $q(5)->type] === ['multiple', 'statements', 'single']);
$check('satu rekaman dipakai dua soal', $q(5)->audio_id > 0 && $q(5)->audio_id === $q(6)->audio_id && get_post_mime_type((int) $q(5)->audio_id) === 'audio/mpeg');
$file = wp_tempnam('ekspor.csv');
file_put_contents($file, QuestionCsv::export(QuestionRepository::ids(['packet' => 'uji-bentuk'])));
$check('ekspor bisa diimpor tanpa perubahan', QuestionImporter::run($file, false, true)['errors'] === [] && array_all(range(1, 6), static fn (int $n): bool => count(QuestionRepository::revisions((int) $q($n)->id)) === 1));
$wpdb->query($wpdb->prepare("UPDATE %i SET status = 'published' WHERE packet = 'uji-bentuk'", Table::Questions->name()));

WP_CLI::log('Simulasi dengan nilai minus');
$terms = get_option('rl_seeded_categories');
$field = $terms['osn/osn-sma/informatika'];
$examId = ExamRepository::save([
    'term_id' => $terms['osn/osn-sma/osn-k'], 'title' => 'Uji bentuk', 'description' => '', 'duration_minutes' => 60, 'slug' => 'uji-bentuk', 'status' => 'published',
    'packet' => 'uji-bentuk', 'min_tier' => 0, 'free_questions' => 0, 'shuffle_questions' => 0, 'wrong_penalty' => 1,
], [['term_id' => $field, 'question_count' => 6, 'passing_score' => null]]);
$user = wp_insert_user(['user_login' => 'uji-bentuk-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT, 'user_email' => wp_generate_password(8, false) . '@example.com']);
$attemptId = AttemptService::startExam($user, $examId);
$attempt = AttemptRepository::findOwned($attemptId, $user);
$option = static fn (int $n, int $index): int => (int) $q($n)->options[$index]->id;
$marks = static fn (int $n, array $values): string => implode(',', array_map(static fn (int $index, int $value): string => $option($n, $index) . ":{$value}", array_keys($values), $values));
$give = static fn (int $n, string $response, ?int $chosen = null): array => ['soal' => (int) $q($n)->id, 'opsi' => $chosen, 'ragu' => false, 'isian' => $response];
AttemptService::save($attempt, [
    // Urutan kiriman dan pilihan milik soal lain tidak berpengaruh.
    $give(1, $option(1, 2) . ':1,' . $option(1, 0) . ':1,' . $option(2, 0) . ':1'),
    $give(2, $marks(2, [1, 0, 1])),
    $give(3, $marks(3, [1, 1, 1])),
    $give(4, $marks(4, [0 => 1, 2 => 1])),
    $give(5, '', $option(5, 0)),
]);
$answers = static fn (): array => array_column(array_column(AttemptRepository::items($attemptId), 'answer'), null, 'question_id');
$check('jawaban bertanda dirapikan', $answers()[$q(1)->id]->response === $marks(1, [0 => 1, 2 => 1]));
$check('nomor kunci tanpa tanda dianggap kosong', (static function () use ($attempt, $give, $option, $answers, $q): bool {
    AttemptService::save($attempt, [$give(3, '', $option(3, 0))]);

    return $answers()[$q(3)->id]->answered_at === null;
})());
AttemptService::save($attempt, [$give(3, $marks(3, [1, 1, 1]))]);

wp_set_current_user($user);
$_REQUEST['sesi'] = $attemptId;
$right = do_shortcode('[rl_ujian]');
AttemptService::save($attempt, [$give(1, $marks(1, [0 => 1, 1 => 1]))]);
$wrong = do_shortcode('[rl_ujian]');
$plain = static fn (string $html): string => (string) preg_replace('/\schecked=\'checked\'/', '', $html);
$check('halaman ujian tidak membocorkan jawaban yang tepat', $plain($right) === $plain($wrong) && ! str_contains($right, 'Uraian uji'));
$check('petunjuk, rekaman, dan aturan minus tampil', str_contains($right, 'Pilih semua jawaban yang tepat') && substr_count($right, '<audio') === 2 && str_contains($right, 'mengurangi nilai 1'));
AttemptService::save($attempt, [$give(1, $marks(1, [0 => 1, 2 => 1]))]);
AttemptService::finish($attemptId);
$scores = array_map(static fn (object $answer): int => (int) $answer->score, $answers());
$check('tepat semua 4, kurang tepat -1, kosong 0', array_values($scores) === [4, 4, -1, -1, 4, 0]);
$done = AttemptRepository::findOwned($attemptId, $user);
$check('nilai akhir 10 dari 24', (int) $done->score === 10 && (int) $done->max_score === 24);
$result = do_shortcode('[rl_hasil]');
$check('hasil menampilkan tanda siswa dan kuncinya', str_contains($result, 'Jawabanmu: Benar · Kunci: Benar') && str_contains($result, 'Salah, skor -1'));
$check('XP tidak pernah berkurang karena nilai minus', (int) $wpdb->get_var($wpdb->prepare('SELECT points FROM %i WHERE attempt_id = %d', Table::Experience->name(), $attemptId)) > 0);

WP_CLI::log('Soal diperbaiki setelah dikerjakan');
$wpdb->query($wpdb->prepare("UPDATE %i SET started_at = started_at - INTERVAL 1 HOUR WHERE id = %d", Table::Attempts->name(), $attemptId));
$wpdb->query($wpdb->prepare("UPDATE %i SET created_at = created_at - INTERVAL 2 HOUR", Table::QuestionRevisions->name()));
wp_set_current_user($admin);
$import([$row(3, 'kompleks', ['skor_b' => 4])]);
$old = QuestionRepository::findManyAt([(int) $q(3)->id], AttemptRepository::findOwned($attemptId, $user)->started_at)[(int) $q(3)->id];
$check('hasil lama memakai kunci lama', AttemptApi::feedback($old, $answers()[$q(3)->id])['benar'] === false && (int) $q(3)->options[1]->weight === 4);

WP_CLI::log('Susunan simulasi di dalam ZIP');
$plan = static fn (string ...$lines): array => ['simulasi.csv' => implode("\n", ['paket,judul,kategori,tingkat,menit,bagian,soal_gratis,acak_soal', ...$lines])];
$planned = static fn (): array => array_column(array_filter(ExamRepository::all(), static fn (object $exam): bool => str_starts_with($exam->packet, 'uji-rencana-')), null, 'packet');
$bad = $import([$row(90, 'pilihan')], $plan(
    'uji-rencana-01,Tanpa nomor,osn/osn-sma,premium,60,osn/osn-sma/informatika=1,,',
    'uji-rencana-02,Simulasi Uji Paket 2,osn/tidak-ada,emas,0,osn/osn-sma/informatika,,',
));
$check('susunan yang salah menolak seluruh file', count($bad['errors']) === 5 && $bad['created'] === 0 && QuestionRepository::idByCode('UJI-BTK-90') === 0 && $planned() === []);
$good = $import([$row(90, 'pilihan')], $plan(
    'uji-rencana-01,Simulasi Uji Paket 1,osn/osn-sma,gratis,60,osn/osn-sma/informatika=4,2,tidak',
    'uji-rencana-02,Simulasi Uji Paket 2,osn/osn-sma,pro,90,osn/osn-sma/informatika=20@65 | osn/osn-sma/matematika=10,,',
));
$exams = $planned();
$check('draf simulasi dibuat dari ZIP', $good['errors'] === [] && $good['exams'] === 2 && count($exams) === 2 && array_unique(array_values(array_column($exams, 'status'))) === ['draft']);
$check('tingkat, waktu, urutan, bagian, dan ambangnya tepat', (int) $exams['uji-rencana-01']->free_questions === 2 && (int) $exams['uji-rencana-01']->shuffle_questions === 0
    && (int) $exams['uji-rencana-02']->shuffle_questions === 1 && (int) $exams['uji-rencana-02']->min_tier === 2
    && (int) $exams['uji-rencana-02']->question_total === 30 && (int) $exams['uji-rencana-02']->sections[0]->passing_score === 65 && $exams['uji-rencana-02']->sections[1]->passing_score === null);
$wpdb->update(Table::Exams->name(), ['status' => 'published'], ['id' => $exams['uji-rencana-01']->id]);
$again = $import([$row(90, 'pilihan')], $plan(
    'uji-rencana-01,Simulasi Lain Paket 1,osn/osn-sma,pro,10,osn/osn-sma/informatika=4,,',
    'uji-rencana-02,Simulasi Uji Paket 2,osn/osn-sma,premium,95,osn/osn-sma/informatika=20,,',
));
$check('simulasi terbit tidak disentuh, draf diperbarui', $again['exams'] === 1 && $planned()['uji-rencana-01']->title === 'Simulasi Uji Paket 1'
    && (int) $planned()['uji-rencana-02']->duration_minutes === 95 && count($planned()['uji-rencana-02']->sections) === 1);

foreach ($exams as $exam) {
    $wpdb->delete(Table::Exams->name(), ['id' => $exam->id]);
    $wpdb->delete(Table::ExamSections->name(), ['exam_id' => $exam->id]);
}

$failures > 0 ? WP_CLI::error("{$failures} pemeriksaan gagal.") : WP_CLI::success('Semua bentuk soal lulus.');
