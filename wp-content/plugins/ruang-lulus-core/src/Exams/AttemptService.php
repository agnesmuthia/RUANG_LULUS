<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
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
            $sections = [];
            $picked = [];

            foreach ($exam->sections as $section) {
                $sectionTerm = (int) $section->term_id;
                $ids = self::pick($userId, $sectionTerm, $statuses, Level::cases(), (int) $section->question_count, array_keys($picked), $exam->packet, $reserved);

                if (count($ids) < $section->question_count) {
                    throw new ExamError($isPreview
                        ? 'Soal belum cukup. Lihat kekurangannya di RUANG LULUS > Simulasi.'
                        : 'Simulasi ini sedang diperbarui. Coba lagi nanti.');
                }

                $exam->shuffle_questions ? shuffle($ids) : sort($ids);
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

            return self::create([
                'user_id' => $userId,
                'exam_id' => $examId,
                'term_id' => $termId,
                'is_preview' => (int) $isPreview,
                'deadline_at' => Time::now("+{$exam->duration_minutes} minutes"),
                'snapshot' => wp_json_encode([
                    'title' => $exam->title,
                    'reference_year' => $exam->reference_year,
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
            $running = AttemptRepository::runningId($userId, null, $termId);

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
                'snapshot' => wp_json_encode([
                    'title' => "Latihan {$category->name}",
                    'sections' => [['term_id' => $termId, 'name' => $category->name, 'count' => count($ids), 'passing' => null]],
                ]),
            ], array_fill_keys($ids, $termId), true);
        });
    }

    public static function secondsLeft(object $attempt): ?int
    {
        return $attempt->deadline_at === null ? null : max(0, strtotime("{$attempt->deadline_at} UTC") - time());
    }

    /**
     * Menyimpan jawaban simulasi. Boleh diubah selama waktu belum habis.
     *
     * @param list<array{soal: int, opsi: int|null, ragu: bool}> $answers
     */
    public static function save(object $attempt, array $answers): void
    {
        global $wpdb;

        self::assertRunning($attempt);

        if ($attempt->exam_id === null) {
            throw new ExamError('Latihan memakai tombol Periksa.');
        }

        foreach ($answers as $answer) {
            // Pilihan harus milik soalnya, dan soalnya harus bagian dari pengerjaan ini.
            $wpdb->query($wpdb->prepare(
                'UPDATE %i a SET
                    a.answered_at = IF(a.option_id <=> NULLIF(%d, 0), a.answered_at, %s),
                    a.option_id = NULLIF(%d, 0),
                    a.is_doubtful = %d
                 WHERE a.attempt_id = %d AND a.question_id = %d
                   AND (%d = 0 OR EXISTS (SELECT 1 FROM %i o WHERE o.id = %d AND o.question_id = a.question_id))',
                Table::AttemptAnswers->name(),
                (int) $answer['opsi'],
                Time::now(),
                (int) $answer['opsi'],
                (int) $answer['ragu'],
                $attempt->id,
                $answer['soal'],
                (int) $answer['opsi'],
                Table::QuestionOptions->name(),
                (int) $answer['opsi'],
            ));
        }
    }

    /** Mengunci dan menilai satu jawaban latihan. Jawaban pertama yang dihitung. */
    public static function check(object $attempt, int $questionId, int $optionId): void
    {
        global $wpdb;

        self::assertRunning($attempt);

        if ($attempt->exam_id !== null) {
            throw new ExamError('Kunci simulasi dibuka setelah selesai.');
        }

        self::locked((int) $attempt->user_id, static function () use ($wpdb, $attempt, $questionId, $optionId): int {
            $tier = MembershipAccess::tierFor((int) $attempt->user_id, (int) $attempt->term_id);

            if (FreePlan::practiceLeft((int) $attempt->user_id, $tier) === 0) {
                throw new ExamError('Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.');
            }

            $wpdb->query($wpdb->prepare(
                'UPDATE %i a INNER JOIN %i o ON o.id = %d AND o.question_id = a.question_id
                 SET a.option_id = o.id, a.answered_at = %s
                 WHERE a.attempt_id = %d AND a.question_id = %d AND a.option_id IS NULL',
                Table::AttemptAnswers->name(),
                Table::QuestionOptions->name(),
                $optionId,
                Time::now(),
                $attempt->id,
                $questionId,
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
            self::grade($attemptId);
            $scores = AttemptRepository::sectionScores($attemptId);
            $wpdb->update(Table::Attempts->name(), [
                'score' => array_sum(array_column($scores, 'score')),
                'max_score' => array_sum(array_column($scores, 'max_score')),
            ], ['id' => $attemptId]);
        }

        $wpdb->query('COMMIT');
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

    /** Hanya soal pilihan ganda biasa yang punya benar atau salah. Soal berbobot dinilai dari skornya. */
    private static function grade(int $attemptId, int $questionId = 0): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "UPDATE %i a INNER JOIN %i q ON q.id = a.question_id LEFT JOIN %i o ON o.id = a.option_id
             SET a.score = COALESCE(o.weight, 0),
                 a.is_correct = IF(q.type = 'weighted', NULL, COALESCE(o.weight, 0) > 0)
             WHERE a.attempt_id = %d AND (%d = 0 OR a.question_id = %d)",
            Table::AttemptAnswers->name(),
            Table::Questions->name(),
            Table::QuestionOptions->name(),
            $attemptId,
            $questionId,
            $questionId,
        ));
    }

    /**
     * Mengambil soal acak. Soal yang belum pernah dilihat siswa didahulukan, lalu soal di luar paket simulasi.
     *
     * @param list<QuestionStatus> $statuses
     * @param list<Level> $levels
     * @param list<int> $exclude
     * @param string $packet Kosong berarti semua paket, kecuali yang ada di $reserved.
     * @param list<string> $reserved
     * @return list<int>
     */
    private static function pick(int $userId, int $termId, array $statuses, array $levels, int $limit, array $exclude = [], string $packet = '', array $reserved = []): array
    {
        global $wpdb;

        $marks = static fn (array $items, string $type): string => implode(',', array_fill(0, count($items), $type));
        $terms = QuestionRepository::termTree($termId);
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
             ORDER BY COALESCE(s.seen, 0), q.packet <> '', RAND() LIMIT %d",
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
