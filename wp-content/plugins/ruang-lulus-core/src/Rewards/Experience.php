<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Support\Time;

/** XP dari sesi yang sudah selesai. Dihitung server dari jawaban yang tersimpan, tidak pernah dikirim browser. */
final class Experience
{
    /** Mencoba soal baru selalu bernilai, walau jawabannya belum tepat. */
    private const int NEW_BASE = 2;

    private const int NEW_BEST = 10;

    private const int REPEAT_BEST = 2;

    private const int EXAM_BONUS = 50;

    /** Simulasi yang hanya dibuka lalu dikumpulkan tidak mendapat bonus. */
    private const float EXAM_EFFORT = 0.8;

    private const int LEVEL_STEP = 50;

    public static function register(): void
    {
        add_action('rl_attempt_finished', static function (int $attemptId): void {
            global $wpdb;

            self::sync((int) $wpdb->get_var($wpdb->prepare('SELECT user_id FROM %i WHERE id = %d', Table::Attempts->name(), $attemptId)));
        });
    }

    /** Menghitung sesi yang belum mendapat XP, termasuk latihan dari sebelum fitur ini ada, lalu membuka lencananya. */
    public static function sync(int $userId): void
    {
        global $wpdb;

        $attempts = $wpdb->get_results($wpdb->prepare(
            "SELECT t.id, t.exam_id, t.kind, t.snapshot, t.submitted_at FROM %i t LEFT JOIN %i x ON x.attempt_id = t.id
             WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0 AND x.attempt_id IS NULL
             ORDER BY t.submitted_at, t.id LIMIT 200",
            Table::Attempts->name(),
            Table::Experience->name(),
            $userId,
        ));

        foreach ($attempts as $attempt) {
            $wpdb->query($wpdb->prepare(
                'INSERT IGNORE INTO %i (attempt_id, user_id, points, is_passed, earned_at) VALUES (%d, %d, %d, %d, %s)',
                Table::Experience->name(),
                $attempt->id,
                $userId,
                self::pointsFor($userId, $attempt),
                (int) self::isPassed($attempt),
                $attempt->submitted_at,
            ));
        }

        $attempts === [] || Badges::award($userId);
    }

    public static function total(int $userId): int
    {
        return self::since($userId, '1970-01-01 00:00:00');
    }

    public static function since(int $userId, string $from): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT SUM(points) FROM %i WHERE user_id = %d AND earned_at >= %s', Table::Experience->name(), $userId, $from));
    }

    public static function ofAttempt(int $attemptId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT points FROM %i WHERE attempt_id = %d', Table::Experience->name(), $attemptId));
    }

    /** @return array{level: int, points: int, from: int, next: int, percent: int} */
    public static function level(int $points): array
    {
        $level = 1;

        while ($points >= self::threshold($level + 1)) {
            ++$level;
        }

        $from = self::threshold($level);
        $next = self::threshold($level + 1);

        return ['level' => $level, 'points' => $points, 'from' => $from, 'next' => $next, 'percent' => (int) floor(($points - $from) / ($next - $from) * 100)];
    }

    /** Level 2 mulai 100 XP, level 3 mulai 300, level 4 mulai 600, dan seterusnya. */
    public static function threshold(int $level): int
    {
        return self::LEVEL_STEP * $level * ($level - 1);
    }

    private static function pointsFor(int $userId, object $attempt): int
    {
        global $wpdb;

        // Soal disebut pernah dikerjakan bila sudah dihitung di sesi sebelumnya. Mengulangnya hanya bernilai setelah berselang sehari.
        $answers = $wpdb->get_results($wpdb->prepare(
            'SELECT a.answered_at, GREATEST(0, a.score / NULLIF((SELECT MAX(o.weight) FROM %i o WHERE o.question_id = a.question_id), 0)) AS ratio,
                    (SELECT MAX(p.answered_at) FROM %i x INNER JOIN %i p ON p.attempt_id = x.attempt_id
                     WHERE x.user_id = %d AND x.attempt_id <> a.attempt_id AND p.question_id = a.question_id) AS previous_at
             FROM %i a WHERE a.attempt_id = %d',
            Table::QuestionOptions->name(),
            Table::Experience->name(),
            Table::AttemptAnswers->name(),
            $userId,
            Table::AttemptAnswers->name(),
            $attempt->id,
        ));
        $points = 0;
        $answered = 0;

        foreach ($answers as $answer) {
            if ($answer->answered_at === null) {
                continue;
            }

            ++$answered;
            $points += match (true) {
                $answer->previous_at === null => self::NEW_BASE + (int) round(self::NEW_BEST * (float) $answer->ratio),
                strtotime($answer->answered_at) - strtotime($answer->previous_at) >= DAY_IN_SECONDS => (int) round(self::REPEAT_BEST * (float) $answer->ratio),
                default => 0,
            };
        }

        $isWhole = $answered > 0 && $answered >= count($answers) * self::EXAM_EFFORT;

        return $points + ($isWhole ? match (true) {
            $attempt->exam_id !== null => self::EXAM_BONUS,
            default => Challenge::bonus(StudyKind::tryFrom($attempt->kind)),
        } : 0);
    }

    /** Simulasi yang semua subtesnya mencapai ambang latihan. */
    private static function isPassed(object $attempt): bool
    {
        $sections = $attempt->exam_id === null ? [] : json_decode((string) $attempt->snapshot, true)['sections'] ?? [];

        if ($sections === [] || ! array_any($sections, static fn (array $section): bool => $section['passing'] !== null)) {
            return false;
        }

        $scores = AttemptRepository::sectionScores((int) $attempt->id);

        return array_all($sections, static fn (array $section): bool => $section['passing'] === null || ($scores[$section['term_id']]->score ?? 0) >= $section['passing']);
    }
}
