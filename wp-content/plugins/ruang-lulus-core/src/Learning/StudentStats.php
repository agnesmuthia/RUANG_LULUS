<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Support\Time;

/** Angka untuk dasbor siswa, dihitung langsung dari jawaban yang tersimpan. */
final class StudentStats
{
    /** @return array{answered: int, correct_percent: int|null} */
    public static function totals(int $userId): array
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(a.answered_at) AS answered, SUM(a.is_correct = 1) AS correct, COUNT(a.is_correct) AS graded
             FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0",
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
        ));

        return [
            'answered' => (int) $row->answered,
            'correct_percent' => $row->graded > 0 ? (int) round($row->correct / $row->graded * 100) : null,
        ];
    }

    /** Jumlah soal yang dijawab hari ini menurut zona waktu situs. */
    public static function answeredToday(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND t.is_preview = 0 AND a.answered_at >= %s',
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
            Time::startOfToday(),
        ));
    }

    /** @return list<object> Pengerjaan selesai terbaru, dengan nilai dalam persen. */
    public static function recentAttempts(int $userId, int $limit = 8, bool $examsOnly = false): array
    {
        global $wpdb;

        $filter = $examsOnly ? 'AND t.exam_id IS NOT NULL' : '';

        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.id, t.term_id, t.submitted_at, e.title,
                    ROUND(GREATEST(0, t.score) / NULLIF(t.max_score, 0) * 100) AS percent
             FROM %i t LEFT JOIN %i e ON e.id = t.exam_id
             WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0 {$filter}
             ORDER BY t.submitted_at DESC, t.id DESC LIMIT %d",
            Table::Attempts->name(),
            Table::Exams->name(),
            $userId,
            $limit,
        ));
    }

    /**
     * Materi dengan skor terendah dalam 30 hari terakhir yang masih punya soal terbit.
     *
     * @return object{term_id: string, percent: string, total: string}|null
     */
    public static function weakestTopic(int $userId): ?object
    {
        global $wpdb;

        // Sarannya berupa latihan singkat, dan soal SKB tidak punya latihan singkat.
        $jobs = JobExams::termIds() ?: [0];
        $marks = implode(',', array_fill(0, count($jobs), '%d'));

        return $wpdb->get_row($wpdb->prepare(
            "SELECT q.term_id, COUNT(*) AS total, ROUND(GREATEST(0, SUM(a.score)) / SUM(m.best) * 100) AS percent
             FROM %i a INNER JOIN %i t ON t.id = a.attempt_id INNER JOIN %i q ON q.id = a.question_id
             INNER JOIN (SELECT question_id, MAX(weight) AS best FROM %i GROUP BY question_id) m ON m.question_id = q.id
             WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0 AND a.answered_at IS NOT NULL
               AND t.submitted_at > %s AND q.status = 'published' AND q.term_id NOT IN ({$marks})
             GROUP BY q.term_id HAVING total >= 3 AND percent < 80 ORDER BY percent, total DESC LIMIT 1",
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            Table::Questions->name(),
            Table::QuestionOptions->name(),
            $userId,
            Time::now('-30 days'),
            ...$jobs,
        ));
    }

    /** @return list<object> Tryout terjadwal yang akan datang. */
    public static function upcomingTryouts(int $limit = 3): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT id, title, starts_at FROM %i
             WHERE status = 'published' AND starts_at > %s ORDER BY starts_at LIMIT %d",
            Table::Exams->name(),
            Time::now(),
            $limit,
        ));
    }
}
