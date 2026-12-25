<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\MarkedAnswer;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionType;
use RuangLulus\Core\Questions\ShortAnswer;
use RuangLulus\Core\Support\Time;

/** Mesin ujian: memulai, menyimpan jawaban, dan menilai. Semua batas waktu dan hak akses diperiksa di sini. */
final class AttemptService
{
    public const int PRACTICE_SIZE = 10;

    /** Toleransi untuk jawaban terakhir yang masih di perjalanan saat waktu habis. */
    private const int GRACE_SECONDS = 15;

    private const int KEEP_PRACTICE_DAYS = 2;

    /** Memulai simulasi, atau melanjutkan yang belum selesai. */
    public static function startExam(int $userId, int $examId): int
    {
        return self::locked($userId, static function () use ($userId, $examId): int {
            $exam = ExamRepository::find($examId) ?? throw new ExamError('Simulasi ini tidak ditemukan.');
            $termId = (int) $exam->term_id;
            self::finishOverdue($userId);
            $running = AttemptRepository::runningId($userId, $examId, $termId);

            if ($running > 0) {
                return $running;
            }

            // Draf hanya bisa dicoba tim, memakai soal yang belum terbit, dan tidak masuk statistik.
            $isPreview = $exam->status !== ExamStatus::Published->value;

            if ($isPreview && ! user_can($userId, Capability::ManageQuestions->value)) {
                throw new ExamError('Simulasi ini tidak ditemukan.');
            }

            if (! $isPreview) {
                self::authorizeExam($exam, $userId);
            }

            $statuses = $isPreview
                ? [QuestionStatus::InReview, QuestionStatus::Verified, QuestionStatus::Published]
                : [QuestionStatus::Published];
            // Simulasi tanpa paket tidak boleh mengambil soal dari paket yang lebih tinggi tingkatnya.
            $reserved = $exam->packet === '' ? ExamRepository::reservedPackets(Tier::from((int) $exam->min_tier)) : [];
            $freeCount = (int) $exam->free_questions;
            $sections = [];
            $picked = [];

            foreach ($exam->sections as $section) {
                $sectionTerm = (int) $section->term_id;
                $ids = self::pick($userId, $sectionTerm, $statuses, Level::cases(), (int) $section->question_count, array_keys($picked), $exam->packet, $reserved, $freeCount > 0);

                if (count($ids) < $section->question_count) {
                    throw new ExamError($isPreview
                        ? 'Soal belum cukup. Lihat kekurangannya di RUANG LULUS > Simulasi.'
                        : 'Simulasi ini sedang diperbarui. Coba lagi nanti.');
                }

                $exam->shuffle_questions && $freeCount === 0 ? shuffle($ids) : sort($ids);
                $picked += array_fill_keys($ids, $sectionTerm);
                $sections[] = [
                    'term_id' => $sectionTerm,
                    'name' => wp_specialchars_decode(get_term($sectionTerm)->name),
                    'count' => (int) $section->question_count,
                    'passing' => $section->passing_score === null ? null : (int) $section->passing_score,
                ];
            }

            if ($picked === []) {
                throw new ExamError('Simulasi ini belum punya soal.');
            }

            $total = count($picked);

            if ($freeCount > 0 && $exam->shuffle_questions) {
                $picked = self::shuffleWithinHalves($picked, $freeCount);
            }

            // Draf selalu terbuka penuh supaya tim bisa memeriksa semua soalnya.
            $isPartial = $freeCount > 0 && $freeCount < $total && ! $isPreview
                && ! MembershipAccess::can($userId, $termId, Tier::Premium);
            $minutes = $isPartial ? self::freeMinutes($exam, $total) : (int) $exam->duration_minutes;

            return self::create([
                'user_id' => $userId,
                'open_count' => $isPartial ? $freeCount : null,
                'exam_id' => $examId,
                'term_id' => $termId,
                'is_preview' => (int) $isPreview,
                'deadline_at' => Time::now("+{$minutes} minutes"),
                'snapshot' => wp_json_encode([
                    'title' => $exam->title,
                    'reference_year' => $exam->reference_year,
                    'penalty' => (int) $exam->wrong_penalty,
                    'sections' => $sections,
                ]),
            ], $picked, (bool) $exam->shuffle_options);
        });
    }

    /** Latihan pendek satu materi. Pembahasan langsung tampil setelah setiap jawaban. */
    public static function startPractice(int $userId, int $termId, ?Level $level): int
    {
        return self::locked($userId, static function () use ($userId, $termId, $level): int {
            $category = Catalog::find($termId) ?? throw new ExamError('Materi ini tidak ditemukan.');

            if (in_array($termId, JobExams::termIds(), true)) {
                throw new ExamError('Soal SKB dikerjakan lewat paket simulasi di halaman mata pelajarannya.');
            }

            $kind = $level->value ?? '';
            $running = AttemptRepository::runningId($userId, null, $termId, $kind);

            if ($running > 0) {
                return $running;
            }

            $tier = MembershipAccess::tierFor($userId, $termId);
            $levels = FreePlan::levels($tier);

            if ($level !== null && ! in_array($level, $levels, true)) {
                throw new ExamError("Tingkat {$level->label()} tersedia untuk Premium.");
            }

            $left = FreePlan::practiceLeft($userId, $tier);

            if ($left === 0) {
                throw new ExamError('Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.');
            }

            $ids = self::pick(
                $userId,
                $termId,
                [QuestionStatus::Published],
                $level === null ? $levels : [$level],
                min(self::PRACTICE_SIZE, $left ?? self::PRACTICE_SIZE),
                reserved: ExamRepository::reservedPackets($tier),
            );

            if ($ids === []) {
                throw new ExamError('Belum ada soal terbit untuk pilihan ini.');
            }

            shuffle($ids);

            return self::create([
                'user_id' => $userId,
                'term_id' => $termId,
                'kind' => $kind,
                'snapshot' => wp_json_encode([
                    'title' => "Latihan {$category->name}",
                    'sections' => [['term_id' => $termId, 'name' => $category->name, 'count' => count($ids), 'passing' => null]],
                ]),
            ], array_fill_keys($ids, $termId), true);
        });
    }

    /**
     * Latihan dari kumpulan soal yang sudah dipilih, misalnya tes awal atau soal tersimpan.
     *
     * @param callable(int): list<int> $choose Menerima jumlah soal paling banyak, mengembalikan ID soal yang boleh dibuka siswa ini.
     */
    public static function startSet(int $userId, StudyKind $kind, int $termId, int $size, callable $choose): int
    {
        return self::locked($userId, static function () use ($userId, $kind, $termId, $size, $choose): int {
            $running = AttemptRepository::runningId($userId, null, $termId, $kind->value);

            if ($running > 0) {
                return $running;
            }

            $category = Catalog::find($termId) ?? throw new ExamError('Ujian ini tidak ditemukan.');
            $left = $kind->isChallenge() ? null : FreePlan::practiceLeft($userId, MembershipAccess::tierFor($userId, $termId));

            if ($left === 0) {
                throw new ExamError('Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.');
            }

            $ids = $choose(min($size, $left ?? $size));
            $ids !== [] || throw new ExamError('Belum ada soal yang cocok untuk sesi ini.');
            $groups = [];

            foreach (QuestionRepository::findMany($ids) as $question) {
                $subtest = Catalog::subtestOf((int) $question->term_id)->id ?? $termId;
                $groups[$subtest][] = (int) $question->id;
            }

            $picked = [];
            $sections = [];

            foreach ($groups as $subtest => $members) {
                $picked += array_fill_keys($members, $subtest);
                $sections[] = ['term_id' => $subtest, 'name' => Catalog::find($subtest)->name ?? $category->name, 'count' => count($members), 'passing' => null];
            }

            return self::create([
                'user_id' => $userId,
                'term_id' => $termId,
                'kind' => $kind->value,
                'snapshot' => wp_json_encode(['title' => "{$kind->label()} {$category->name}", 'sections' => $sections]),
            ], $picked, true);
        });
    }

    /** Waktu untuk bagian gratis, sebanding dengan jumlah soalnya. */
    public static function freeMinutes(object $exam, int $total): int
    {
        return (int) ceil($exam->duration_minutes * $exam->free_questions / max(1, $total));
    }

    /** Membuka soal lanjutan bila siswa sudah menjadi member saat simulasinya masih berjalan. Waktunya ikut ditambah. */
    public static function unlock(object $attempt): void
    {
        global $wpdb;

        if ($attempt->open_count === null || $attempt->status !== 'running' || ! MembershipAccess::can((int) $attempt->user_id, (int) $attempt->term_id, Tier::Premium)) {
            return;
        }

        $exam = ExamRepository::find((int) $attempt->exam_id);
        $extra = $exam === null ? 0 : (int) $exam->duration_minutes - self::freeMinutes($exam, (int) $attempt->question_count);
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET open_count = NULL, deadline_at = deadline_at + INTERVAL %d MINUTE WHERE id = %d AND open_count IS NOT NULL AND status = 'running'",
            Table::Attempts->name(),
            max(0, $extra),
            $attempt->id,
        ));
    }

    public static function secondsLeft(object $attempt): ?int
    {
        return $attempt->deadline_at === null ? null : max(0, strtotime("{$attempt->deadline_at} UTC") - time());
    }

    /**
     * Menyimpan jawaban simulasi. Boleh diubah selama waktu belum habis.
     *
     * @param list<array{soal: int, opsi: int|null, ragu: bool, isian?: string|null}> $answers
     */
    public static function save(object $attempt, array $answers): void
    {
        global $wpdb;

        self::assertRunning($attempt);

        if ($attempt->exam_id === null) {
            throw new ExamError('Latihan memakai tombol Periksa.');
        }

        $answers = self::resolve($answers, $attempt->started_at);

        foreach ($answers as $answer) {
            // Pilihan harus milik soalnya, dan soalnya harus bagian dari pengerjaan ini.
            $wpdb->query($wpdb->prepare(
                "UPDATE %i a SET
                    a.answered_at = CASE WHEN %d = 0 AND %s = '' THEN NULL
                        WHEN a.option_id <=> NULLIF(%d, 0) AND a.response = %s THEN a.answered_at ELSE %s END,
                    a.option_id = NULLIF(%d, 0),
                    a.response = %s,
                    a.is_doubtful = %d
                 WHERE a.attempt_id = %d AND a.question_id = %d AND a.position <= %d
                   AND (%d = 0 OR EXISTS (SELECT 1 FROM %i o WHERE o.id = %d AND o.question_id = a.question_id))",
                Table::AttemptAnswers->name(),
                (int) $answer['opsi'],
                $answer['isian'],
                (int) $answer['opsi'],
                $answer['isian'],
                Time::now(),
                (int) $answer['opsi'],
                $answer['isian'],
                (int) $answer['ragu'],
                $attempt->id,
                $answer['soal'],
                // Soal di luar bagian gratis tidak bisa dijawab.
                (int) ($attempt->open_count ?? $attempt->question_count),
                (int) $answer['opsi'],
                Table::QuestionOptions->name(),
                (int) $answer['opsi'],
            ));
        }
    }

    /**
     * Isian dan jawaban bertanda dicocokkan dengan kuncinya di sini. Bila yang dikirim hanya nomor pilihan,
     * jawabannya dianggap kosong, supaya kunci tidak bisa ditebak lewat nomor.
     *
     * @param list<array{soal: int, opsi: int|null, ragu: bool, isian?: string|null}> $answers
     * @return list<array{soal: int, opsi: int|null, ragu: bool, isian: string}>
     */
    private static function resolve(array $answers, string $startedAt): array
    {
        $questions = QuestionRepository::findManyAt(array_column($answers, 'soal'), $startedAt);

        return array_map(static function (array $answer) use ($questions): array {
            $question = $questions[$answer['soal']] ?? null;
            [$option, $response] = $question === null ? [$answer['opsi'], ''] : self::match($question, $answer['opsi'], (string) ($answer['isian'] ?? ''));

            return ['isian' => $response, 'opsi' => $option] + $answer;
        }, $answers);
    }

    /**
     * Pilihan yang ditunjuk sebuah jawaban, dan tulisan jawaban yang disimpan bersamanya.
     *
     * @return array{int|null, string}
     */
    public static function match(object $question, ?int $option, string $response): array
    {
        $type = QuestionType::from($question->type);
        $response = match (true) {
            $type === QuestionType::Short => ShortAnswer::tidy($response),
            $type->hasMarks() => MarkedAnswer::tidy($response, $question),
            default => '',
        };

        return [match (true) {
            $type === QuestionType::Short => ShortAnswer::match($response, $question->options),
            $type->hasMarks() => MarkedAnswer::match($response, $question),
            default => $option,
        }, $response];
    }

    /** Mengunci dan menilai satu jawaban latihan. Jawaban pertama yang dihitung. */
    public static function check(object $attempt, int $questionId, int $optionId, string $response = ''): void
    {
        global $wpdb;

        self::assertRunning($attempt);

        if ($attempt->exam_id !== null) {
            throw new ExamError('Kunci simulasi dibuka setelah selesai.');
        }

        self::locked((int) $attempt->user_id, static function () use ($wpdb, $attempt, $questionId, $optionId, $response): int {
            $tier = MembershipAccess::tierFor((int) $attempt->user_id, (int) $attempt->term_id);
            $isChallenge = StudyKind::tryFrom($attempt->kind)?->isChallenge() ?? false;

            if (! $isChallenge && FreePlan::practiceLeft((int) $attempt->user_id, $tier) === 0) {
                throw new ExamError('Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.');
            }

            [['opsi' => $optionId, 'isian' => $response]] = self::resolve([['soal' => $questionId, 'opsi' => $optionId, 'ragu' => false, 'isian' => $response]], $attempt->started_at);
            $wpdb->query($wpdb->prepare(
                "UPDATE %i a LEFT JOIN %i o ON o.id = %d AND o.question_id = a.question_id
                 SET a.option_id = o.id, a.response = %s, a.answered_at = %s
                 WHERE a.attempt_id = %d AND a.question_id = %d AND a.answered_at IS NULL AND (o.id IS NOT NULL OR %s <> '')",
                Table::AttemptAnswers->name(),
                Table::QuestionOptions->name(),
                (int) $optionId,
                $response,
                Time::now(),
                $attempt->id,
                $questionId,
                $response,
            ));
            self::grade((int) $attempt->id, $questionId);

            return 0;
        });
    }

    /** Aman dipanggil berkali-kali: hanya panggilan pertama yang menilai. */
    public static function finish(int $attemptId): void
    {
        global $wpdb;

        $wpdb->query('START TRANSACTION');
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'submitted', submitted_at = LEAST(%s, COALESCE(deadline_at, %s)) WHERE id = %d AND status = 'running'",
            Table::Attempts->name(),
            Time::now(),
            Time::now(),
            $attemptId,
        ));

        if ($claimed) {
            self::dropLocked($attemptId);
            self::grade($attemptId);
            $scores = AttemptRepository::sectionScores($attemptId);
            $wpdb->update(Table::Attempts->name(), [
                'score' => array_sum(array_column($scores, 'score')),
                'max_score' => array_sum(array_column($scores, 'max_score')),
            ], ['id' => $attemptId]);
        }

        $wpdb->query('COMMIT');
        $claimed && do_action('rl_attempt_finished', $attemptId);
    }

    /** Menilai simulasi yang waktunya habis walau siswa menutup browser, dan latihan yang ditinggalkan. */
    public static function finishOverdue(int $userId = 0): void
    {
        global $wpdb;

        $overdue = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE status = 'running' AND (%d = 0 OR user_id = %d)
             AND (deadline_at <= %s OR (deadline_at IS NULL AND started_at <= %s)) LIMIT 500",
            Table::Attempts->name(),
            $userId,
            $userId,
            Time::now('-' . self::GRACE_SECONDS . ' seconds'),
            Time::now('-' . self::KEEP_PRACTICE_DAYS . ' days'),
        ));

        foreach ($overdue as $id) {
            self::finish((int) $id);
        }
    }

    /** Bagian yang tidak pernah dibuka tidak ikut dinilai, jadi nilainya hanya dari soal yang bisa dikerjakan. */
    private static function dropLocked(int $attemptId): void
    {
        global $wpdb;

        $attempt = $wpdb->get_row($wpdb->prepare(
            'SELECT open_count, question_count, snapshot FROM %i WHERE id = %d AND open_count IS NOT NULL',
            Table::Attempts->name(),
            $attemptId,
        ));

        if ($attempt === null) {
            return;
        }

        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE attempt_id = %d AND position > %d', Table::AttemptAnswers->name(), $attemptId, $attempt->open_count));
        $counts = array_column($wpdb->get_results($wpdb->prepare(
            'SELECT section_term_id, COUNT(*) AS total FROM %i WHERE attempt_id = %d GROUP BY section_term_id',
            Table::AttemptAnswers->name(),
            $attemptId,
        )), 'total', 'section_term_id');
        $snapshot = json_decode((string) $attempt->snapshot, true);
        $snapshot['total'] = (int) $attempt->question_count;
        // Ambang nilai berlaku untuk simulasi utuh, jadi tidak dipakai pada sebagian soal.
        $snapshot['sections'] = array_values(array_map(
            static fn (array $section): array => ['count' => (int) $counts[$section['term_id']], 'passing' => null] + $section,
            array_filter($snapshot['sections'], static fn (array $section): bool => isset($counts[$section['term_id']])),
        ));
        $wpdb->update(Table::Attempts->name(), [
            'question_count' => $attempt->open_count,
            'snapshot' => wp_json_encode($snapshot),
        ], ['id' => $attemptId]);
    }

    /**
     * Mengacak soal tanpa memindahkannya antara bagian gratis dan bagian member.
     *
     * @param array<int, int> $picked ID soal => ID kategori subtes.
     * @return array<int, int>
     */
    private static function shuffleWithinHalves(array $picked, int $freeCount): array
    {
        $groups = [];

        foreach (array_keys($picked) as $index => $questionId) {
            $groups[$picked[$questionId] . ($index < $freeCount ? '-gratis' : '-member')][] = $questionId;
        }

        $shuffled = [];

        foreach ($groups as $ids) {
            shuffle($ids);

            foreach ($ids as $questionId) {
                $shuffled[$questionId] = $picked[$questionId];
            }
        }

        return $shuffled;
    }

    private static function assertRunning(object $attempt): void
    {
        $isLate = $attempt->deadline_at !== null && $attempt->deadline_at < Time::now('-' . self::GRACE_SECONDS . ' seconds');

        if ($attempt->status !== 'running' || $isLate) {
            throw new ExamError('Waktu sudah habis atau sesi ini sudah selesai.');
        }
    }

    private static function authorizeExam(object $exam, int $userId): void
    {
        $now = Time::now();

        if (($exam->starts_at !== null && $exam->starts_at > $now) || ($exam->ends_at !== null && $exam->ends_at <= $now)) {
            throw new ExamError('Simulasi ini tidak sedang dibuka.');
        }

        $tier = MembershipAccess::tierFor($userId, (int) $exam->term_id);
        $required = Tier::tryFrom((int) $exam->min_tier) ?? Tier::Pro;

        if (! $tier->covers($required)) {
            throw new ExamError("Simulasi ini untuk {$required->label()}.");
        }

        if (FreePlan::simulationsLeft($userId, $tier) === 0) {
            throw new ExamError('Jatah simulasi gratis untuk tujuh hari ini sudah terpakai. Sambil menunggu, kerjakan latihan per materi.');
        }
    }

    /** Soal berbobot dinilai dari skornya. Bentuk lain benar atau salah, dan yang salah bisa mengurangi nilai simulasi. */
    private static function grade(int $attemptId, int $questionId = 0): void
    {
        global $wpdb;

        $snapshot = (string) $wpdb->get_var($wpdb->prepare('SELECT snapshot FROM %i WHERE id = %d', Table::Attempts->name(), $attemptId));
        $penalty = (int) (json_decode($snapshot, true)['penalty'] ?? 0);
        $wpdb->query($wpdb->prepare(
            "UPDATE %i a INNER JOIN %i q ON q.id = a.question_id LEFT JOIN %i o ON o.id = a.option_id
             SET a.score = IF(q.type <> 'weighted' AND a.answered_at IS NOT NULL AND COALESCE(o.weight, 0) = 0, -%d, COALESCE(o.weight, 0)),
                 a.is_correct = IF(q.type = 'weighted', NULL, COALESCE(o.weight, 0) > 0)
             WHERE a.attempt_id = %d AND (%d = 0 OR a.question_id = %d)",
            Table::AttemptAnswers->name(),
            Table::Questions->name(),
            Table::QuestionOptions->name(),
            $penalty,
            $attemptId,
            $questionId,
            $questionId,
        ));

        self::gradeEarlierVersions($attemptId, $penalty);
    }

    /** Soal yang diganti setelah sesi dimulai dinilai dengan kunci yang berlaku saat siswa mengerjakannya. */
    private static function gradeEarlierVersions(int $attemptId, int $penalty): void
    {
        global $wpdb;

        $answers = $wpdb->get_results($wpdb->prepare(
            'SELECT a.question_id, a.option_id, a.answered_at, t.started_at FROM %i a INNER JOIN %i t ON t.id = a.attempt_id WHERE a.attempt_id = %d',
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $attemptId,
        ));
        $given = array_column($answers, null, 'question_id');

        foreach (QuestionRepository::earlierVersions(array_keys($given), $answers[0]->started_at ?? '') as $id => $question) {
            $score = (int) (array_column($question->options, 'weight', 'id')[$given[$id]->option_id ?? 0] ?? 0);
            $isWeighted = $question->type === QuestionType::Weighted->value;
            $wpdb->update(
                Table::AttemptAnswers->name(),
                [
                    'score' => $score === 0 && ! $isWeighted && $given[$id]->answered_at !== null ? -$penalty : $score,
                    'is_correct' => $isWeighted ? null : (int) ($score > 0),
                ],
                ['attempt_id' => $attemptId, 'question_id' => $id],
            );
        }
    }

    /**
     * Mengambil soal acak. Soal yang belum pernah dilihat siswa didahulukan, lalu soal di luar paket simulasi.
     *
     * @param list<QuestionStatus> $statuses
     * @param list<Level> $levels
     * @param list<int> $exclude
     * @param string $packet Kosong berarti semua paket, kecuali yang ada di $reserved.
     * @param list<string> $reserved
     * @param bool $inOrder Selalu soal yang sama menurut urutan impornya, supaya bagian gratis tidak berganti isi.
     * @return list<int>
     */
    private static function pick(int $userId, int $termId, array $statuses, array $levels, int $limit, array $exclude = [], string $packet = '', array $reserved = [], bool $inOrder = false): array
    {
        global $wpdb;

        $marks = static fn (array $items, string $type): string => implode(',', array_fill(0, count($items), $type));
        $terms = QuestionRepository::termTree($termId);
        $jobs = JobExams::termIds();
        // Soal SKB hanya keluar lewat paket SKB, walaupun kategorinya berada di bawah CPNS.
        $terms = in_array($termId, $jobs, true) ? $terms : array_values(array_diff($terms, $jobs));
        $order = $inOrder ? 'q.id' : "COALESCE(s.seen, 0), q.packet <> '', RAND()";
        $exclude = $exclude ?: [0];
        $reserved = $reserved ?: ['-'];

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT q.id FROM %i q LEFT JOIN (
                SELECT a.question_id, COUNT(*) AS seen FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
                WHERE t.user_id = %d GROUP BY a.question_id
             ) s ON s.question_id = q.id
             WHERE q.term_id IN ({$marks($terms, '%d')}) AND q.status IN ({$marks($statuses, '%s')})
               AND q.level IN ({$marks($levels, '%s')}) AND q.id NOT IN ({$marks($exclude, '%d')})
               AND (%s = '' OR q.packet = %s) AND q.packet NOT IN ({$marks($reserved, '%s')})
             ORDER BY {$order} LIMIT %d",
            [
                Table::Questions->name(), Table::AttemptAnswers->name(), Table::Attempts->name(), $userId,
                ...$terms, ...array_column($statuses, 'value'), ...array_column($levels, 'value'), ...$exclude, $packet, $packet, ...$reserved, $limit,
            ],
        )));
    }

    /**
     * @param array<string, mixed> $attempt
     * @param array<int, int> $questions ID soal => ID kategori subtes, sesuai urutan tampil.
     */
    private static function create(array $attempt, array $questions, bool $shuffleOptions): int
    {
        global $wpdb;

        $details = QuestionRepository::findMany(array_keys($questions));
        $wpdb->query('START TRANSACTION');
        $wpdb->insert(Table::Attempts->name(), $attempt + [
            'status' => 'running',
            'question_count' => count($questions),
            'started_at' => Time::now(),
        ]);
        $attemptId = (int) $wpdb->insert_id;
        $rows = [];
        $position = 0;

        foreach ($questions as $questionId => $sectionTerm) {
            $options = array_column($details[$questionId]->options, 'id');
            $shuffleOptions && shuffle($options);
            $rows[] = $wpdb->prepare('(%d, %d, %d, %d, %s)', $attemptId, $questionId, $sectionTerm, ++$position, implode(',', $options));
        }

        $saved = $attemptId > 0 && $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (attempt_id, question_id, section_term_id, position, option_order) VALUES ',
            Table::AttemptAnswers->name(),
        ) . implode(',', $rows)) === count($rows);

        $wpdb->query($saved ? 'COMMIT' : 'ROLLBACK');

        return $saved ? $attemptId : throw new ExamError('Sesi belum berhasil dibuat. Coba lagi.');
    }

    /** Klik ganda atau dua tab tidak boleh membuat dua sesi atau melewati kuota. */
    private static function locked(int $userId, callable $task): int
    {
        global $wpdb;

        $name = substr(hash('sha256', DB_NAME . $wpdb->prefix . "rl-attempt-{$userId}"), 0, 60);

        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $name)) !== 1) {
            throw new ExamError('Permintaan sebelumnya masih diproses. Coba lagi sebentar.');
        }

        try {
            return $task();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }
}
