<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Angka untuk dasbor siswa, dihitung langsung dari jawaban yang tersimpan. */
final class StudentStats
{
    /** @return array{answered: int, correct_percent: int|null} */
    public static function totals(int $userId): array
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(a.option_id) AS answered, SUM(a.is_correct = 1) AS correct, COUNT(a.is_correct) AS graded
             FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND t.status = 'submitted'",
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

        $midnight = current_datetime()->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND a.option_id IS NOT NULL AND a.answered_at >= %s',
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
            $midnight->format(Time::DB_FORMAT),
        ));
    }

    /** @return list<object> Pengerjaan selesai terbaru, dengan nilai dalam persen. */
    public static function recentAttempts(int $userId, int $limit = 8): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT t.id, t.term_id, t.submitted_at, e.title,
                    ROUND(t.score / NULLIF(t.max_score, 0) * 100) AS percent
             FROM %i t LEFT JOIN %i e ON e.id = t.exam_id
             WHERE t.user_id = %d AND t.status = 'submitted'
             ORDER BY t.submitted_at DESC, t.id DESC LIMIT %d",
            Table::Attempts->name(),
            Table::Exams->name(),
            $userId,
            $limit,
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
