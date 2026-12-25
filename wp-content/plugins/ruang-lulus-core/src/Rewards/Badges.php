<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Support\Time;

/** Lencana yang sudah didapat siswa. Lencana yang terbuka tidak pernah dicabut. */
final class Badges
{
    /** Membuka lencana yang syaratnya sudah terpenuhi. Aman dipanggil berkali-kali. */
    public static function award(int $userId): void
    {
        global $wpdb;

        $stats = self::stats($userId);
        $owned = self::owned($userId);

        foreach (Badge::cases() as $badge) {
            if (! isset($owned[$badge->value]) && $stats[$badge->stat()] >= $badge->goal()) {
                $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (user_id, badge, earned_at) VALUES (%d, %s, %s)', Table::Badges->name(), $userId, $badge->value, Time::now()));
            }
        }
    }

    /** @return array<string, string> Kode lencana dan waktu didapatnya. */
    public static function owned(int $userId): array
    {
        global $wpdb;

        return array_column($wpdb->get_results($wpdb->prepare('SELECT badge, earned_at FROM %i WHERE user_id = %d ORDER BY earned_at DESC', Table::Badges->name(), $userId)), 'earned_at', 'badge');
    }

    /**
     * Semua lencana: yang sudah didapat lebih dulu, lalu yang paling dekat tercapai.
     *
     * @return list<array{badge: Badge, earned_at: string|null, count: int, percent: int}>
     */
    public static function progress(int $userId): array
    {
        $owned = self::owned($userId);
        $stats = self::stats($userId);
        $rows = array_map(static function (Badge $badge) use ($owned, $stats): array {
            $count = min($badge->goal(), $stats[$badge->stat()]);

            return ['badge' => $badge, 'earned_at' => $owned[$badge->value] ?? null, 'count' => $count, 'percent' => (int) floor($count / $badge->goal() * 100)];
        }, Badge::cases());
        usort($rows, static fn (array $a, array $b): int => [$b['earned_at'] !== null, $b['percent']] <=> [$a['earned_at'] !== null, $a['percent']]);

        return $rows;
    }

    /** @return list<Badge> Lencana yang terbuka saat sesi ini dikumpulkan. */
    public static function openedBy(object $attempt): array
    {
        $end = strtotime($attempt->submitted_at) + MINUTE_IN_SECONDS;
        $codes = array_filter(self::owned((int) $attempt->user_id), static fn (string $earned): bool => $earned >= $attempt->submitted_at && strtotime($earned) < $end);

        return array_values(array_filter(array_map(Badge::tryFrom(...), array_keys($codes))));
    }

    /** @return array{sessions: int, exams: int, passed: int, challenges: int, answered: int, streak: int, repaired: int} */
    private static function stats(int $userId): array
    {
        global $wpdb;

        $sessions = $wpdb->get_row($wpdb->prepare(
            'SELECT COUNT(*) AS sessions, COALESCE(SUM(t.exam_id IS NOT NULL), 0) AS exams, COALESCE(SUM(x.is_passed), 0) AS passed, COALESCE(SUM(t.kind = %s), 0) AS challenges
             FROM %i x INNER JOIN %i t ON t.id = x.attempt_id WHERE x.user_id = %d AND x.points > 0',
            StudyKind::Daily->value,
            Table::Experience->name(),
            Table::Attempts->name(),
            $userId,
        ), ARRAY_A);

        // Diperbaiki: pernah dijawab di bawah 60%, lalu dijawab 60% ke atas setelahnya.
        $answers = $wpdb->get_row($wpdb->prepare(
            'SELECT COALESCE(SUM(total), 0) AS answered, COALESCE(SUM(last_right > first_wrong), 0) AS repaired FROM (
                SELECT COUNT(*) AS total, MIN(IF(ratio < 0.6, answered_at, NULL)) AS first_wrong, MAX(IF(ratio >= 0.6, answered_at, NULL)) AS last_right FROM (
                    SELECT a.question_id, a.answered_at, COALESCE(a.score / NULLIF((SELECT MAX(o.weight) FROM %i o WHERE o.question_id = a.question_id), 0), 0) AS ratio
                    FROM %i x INNER JOIN %i a ON a.attempt_id = x.attempt_id WHERE x.user_id = %d AND a.answered_at IS NOT NULL
                ) r GROUP BY question_id
             ) q',
            Table::QuestionOptions->name(),
            Table::Experience->name(),
            Table::AttemptAnswers->name(),
            $userId,
        ), ARRAY_A);

        return array_map(intval(...), $sessions + $answers) + ['streak' => AnswerHistory::longestStreak($userId)];
    }
}
