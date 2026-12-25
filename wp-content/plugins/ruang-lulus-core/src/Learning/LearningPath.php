<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Support\Time;
use WP_Post;

/**
 * Jalur belajar Pro untuk satu ujian: tes awal, tiga materi terlemah, simulasi, lalu evaluasi.
 * Materi fokus disimpan, supaya tujuannya tidak berpindah-pindah setiap kali siswa menjawab soal.
 */
final class LearningPath
{
    public const int PRETEST_SIZE = 20;

    private const int FOCUS = 3;
    private const int PASS_PERCENT = 70;
    /** Yang dinilai adalah sepuluh jawaban terakhir, jadi kesalahan lama tidak menghambat selamanya. */
    private const int WINDOW = 10;

    private const string META = 'rl_path';
    private const string META_READ = 'rl_read_lessons';

    public static function isOpen(int $userId, int $examId): bool
    {
        return MembershipAccess::can($userId, $examId, Tier::Pro);
    }

    /**
     * @return array{round: int, pretest: object|null, focus: list<array<string, mixed>>, simulation: array{done: object|null, next: object|null}, isReady: bool}
     */
    public static function for(int $userId, Category $exam): array
    {
        $state = self::state($userId, $exam->id);
        $pretest = self::attempt($userId, $exam->id, "t.kind = 'pretest'", '');

        if ($state === null && $pretest !== null) {
            $state = self::start($userId, $exam->id, 1);
        }

        if ($state === null) {
            return ['round' => 1, 'pretest' => null, 'focus' => [], 'simulation' => ['done' => null, 'next' => null], 'isReady' => false];
        }

        $answers = array_filter(AnswerHistory::latest($userId, $exam->id), static fn (object $answer): bool => $answer->answered_at >= $state['at']);
        $stock = self::stock($userId, $exam->id);
        $read = self::readLessons($userId);
        $focus = [];

        foreach ($state['focus'] as $termId => $before) {
            $category = Catalog::find($termId);

            if ($category !== null) {
                $mine = array_values(array_filter($answers, static fn (object $answer): bool => $answer->term_id === $termId));
                $lessons = Lessons::under($category)['lessons'];
                $drills = self::drills($mine, $stock[$termId] ?? []);
                $focus[] = [
                    'category' => $category,
                    'subtest' => Catalog::subtestOf($termId),
                    'before' => $before,
                    'now' => $mine === [] ? null : AnswerHistory::percent($mine),
                    'lessons' => array_map(static fn (WP_Post $post): array => ['post' => $post, 'isRead' => in_array($post->ID, $read, true)], $lessons),
                    'drills' => $drills,
                    'isDone' => array_all($lessons, static fn (WP_Post $post): bool => in_array($post->ID, $read, true))
                        && array_all($drills, static fn (array $drill): bool => $drill['isDone']),
                ];
            }
        }

        $done = self::attempt($userId, $exam->id, 't.exam_id IS NOT NULL', $state['at']);

        return [
            'round' => $state['round'],
            'pretest' => $pretest,
            'focus' => $focus,
            'simulation' => ['done' => $done, 'next' => self::nextExam($userId, $exam->id)],
            // Putaran baru boleh dimulai setelah simulasi, walau latihannya belum selesai semua.
            'isReady' => $done !== null,
        ];
    }

    /** Memilih materi fokus baru dari semua jawaban terakhir. */
    public static function nextRound(int $userId, Category $exam): void
    {
        $path = self::for($userId, $exam);

        if ($path['isReady']) {
            self::start($userId, $exam->id, $path['round'] + 1);
        }
    }

    public static function markRead(int $userId, int $postId): void
    {
        update_user_meta($userId, self::META_READ, array_values(array_unique([...self::readLessons($userId), $postId])));
    }

    /** @return list<int> */
    private static function readLessons(int $userId): array
    {
        return array_map(intval(...), (array) (get_user_meta($userId, self::META_READ, true) ?: []));
    }

    /** @return array{round: int, at: string, focus: array<int, int>}|null */
    private static function state(int $userId, int $examId): ?array
    {
        return ((array) (get_user_meta($userId, self::META, true) ?: []))[$examId] ?? null;
    }

    /** @return array{round: int, at: string, focus: array<int, int>} */
    private static function start(int $userId, int $examId, int $round): array
    {
        $stock = self::stock($userId, $examId);
        $topics = [];

        foreach (AnswerHistory::latest($userId, $examId) as $answer) {
            if (isset($stock[$answer->term_id])) {
                $topics[$answer->term_id][] = $answer;
            }
        }

        // Ditambah satu jawaban benar dan satu salah, supaya materi dengan satu jawaban salah tidak langsung dianggap terlemah.
        $rank = array_map(static fn (array $answers): float => (array_sum(array_column($answers, 'ratio')) + 1) / (count($answers) + 2), $topics);
        asort($rank);
        $focus = array_slice($rank, 0, self::FOCUS, true);
        $state = [
            'round' => $round,
            'at' => Time::now(),
            'focus' => array_map(static fn (array $answers): int => AnswerHistory::percent($answers), array_replace($focus, array_intersect_key($topics, $focus))),
        ];
        update_user_meta($userId, self::META, [$examId => $state] + (array) (get_user_meta($userId, self::META, true) ?: []));

        return $state;
    }

    /** @return array<int, array<string, int>> Jumlah soal yang bisa dilatih: [materi => [tingkat => jumlah]]. */
    private static function stock(int $userId, int $examId): array
    {
        $stock = [];

        foreach (QuestionPool::rows($userId, $examId) as $row) {
            $stock[(int) $row->term_id][$row->level] = ($stock[(int) $row->term_id][$row->level] ?? 0) + 1;
        }

        return $stock;
    }

    /**
     * Latihan bertahap. Tingkat yang belum punya soal dilewati.
     *
     * @param list<object> $answers Jawaban materi ini selama putaran berjalan, yang terbaru lebih dulu.
     * @param array<string, int> $stock
     * @return list<array{level: Level, answered: int, needed: int, percent: int, isDone: bool}>
     */
    private static function drills(array $answers, array $stock): array
    {
        $drills = [];

        foreach (Level::cases() as $level) {
            if (! isset($stock[$level->value])) {
                continue;
            }

            $recent = array_slice(array_values(array_filter($answers, static fn (object $answer): bool => $answer->level === $level->value)), 0, self::WINDOW);
            $needed = min(MasteryLevel::ENOUGH, $stock[$level->value]);
            $percent = AnswerHistory::percent($recent);
            $drills[] = [
                'level' => $level,
                'answered' => count($recent),
                'needed' => $needed,
                'percent' => $percent,
                'isDone' => count($recent) >= $needed && $percent >= self::PASS_PERCENT,
            ];
        }

        return $drills;
    }

    /** Pengerjaan terakhir yang selesai setelah waktu ini. $condition selalu teks tetap dari kelas ini. */
    private static function attempt(int $userId, int $examId, string $condition, string $since): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT t.id, t.submitted_at, ROUND(GREATEST(0, t.score) / NULLIF(t.max_score, 0) * 100) AS percent FROM %i t
             WHERE t.user_id = %d AND t.term_id = %d AND t.status = 'submitted' AND t.is_preview = 0 AND {$condition} AND t.started_at >= %s
             ORDER BY t.id DESC LIMIT 1",
            Table::Attempts->name(),
            $userId,
            $examId,
            $since ?: '2000-01-01 00:00:00',
        ));
    }

    /** Paket berikutnya yang belum pernah dikerjakan, atau yang paling lama ditinggalkan bila semuanya sudah. */
    private static function nextExam(int $userId, int $examId): ?object
    {
        global $wpdb;

        $tier = MembershipAccess::tierFor($userId, $examId);
        $now = Time::now();
        $exams = array_filter(ExamRepository::open([$examId]), static fn (object $exam): bool => $tier->covers(Tier::from((int) $exam->min_tier))
            && ($exam->starts_at === null || $exam->starts_at <= $now) && ($exam->ends_at === null || $exam->ends_at > $now));
        $last = array_column($wpdb->get_results($wpdb->prepare(
            'SELECT exam_id, MAX(started_at) AS started FROM %i WHERE user_id = %d AND exam_id IS NOT NULL GROUP BY exam_id',
            Table::Attempts->name(),
            $userId,
        )), 'started', 'exam_id');
        usort($exams, static fn (object $a, object $b): int => [$last[$a->id] ?? '', 0] <=> [$last[$b->id] ?? '', 0] ?: strnatcmp($a->title, $b->title));

        return $exams[0] ?? null;
    }

    public static function startPretest(int $userId, int $examId): int
    {
        return AttemptService::startSet(
            $userId,
            StudyKind::Pretest,
            $examId,
            self::PRETEST_SIZE,
            static fn (int $size): array => QuestionPool::spread($userId, $examId, $size),
        );
    }
}
