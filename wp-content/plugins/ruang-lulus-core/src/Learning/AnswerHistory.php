<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use DateTimeImmutable;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Support\Time;

/** Jawaban siswa dari sesi yang sudah selesai. */
final class AnswerHistory
{
    /** Nilai soal berbobot di bawah batas ini dihitung belum tepat, sama seperti jawaban salah. */
    private const float CLOSE_ENOUGH = 0.6;

    /**
     * Jawaban terakhir untuk setiap soal, yang terbaru lebih dulu. Soal yang sudah diperbaiki tidak dihitung salah lagi.
     *
     * @param string $until Waktu UTC. Kosong berarti sampai sekarang.
     * @return list<object{question_id: int, term_id: int, topic: string, level: string, ratio: float, is_right: bool, answered_at: string}>
     */
    public static function latest(int $userId, int $examId, string $until = ''): array
    {
        global $wpdb;

        $terms = array_map(intval(...), QuestionRepository::termTree($examId));
        $marks = implode(',', array_fill(0, count($terms), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.question_id, s.term_id, s.topic, s.level, s.answered_at,
                    s.score / NULLIF((SELECT MAX(o.weight) FROM %i o WHERE o.question_id = s.question_id), 0) AS ratio
             FROM (
                SELECT a.question_id, a.score, a.answered_at, q.term_id, q.topic, q.level,
                       ROW_NUMBER() OVER (PARTITION BY a.question_id ORDER BY a.answered_at DESC, t.id DESC) AS position
                FROM %i t INNER JOIN %i a ON a.attempt_id = t.id INNER JOIN %i q ON q.id = a.question_id
                WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0
                  AND a.answered_at IS NOT NULL AND a.answered_at < %s AND q.term_id IN ({$marks})
             ) s WHERE s.position = 1 ORDER BY s.answered_at DESC",
            Table::QuestionOptions->name(),
            Table::Attempts->name(),
            Table::AttemptAnswers->name(),
            Table::Questions->name(),
            $userId,
            $until ?: Time::now('+1 minute'),
            ...$terms,
        ));

        return array_map(static fn (object $row): object => (object) [
            'question_id' => (int) $row->question_id,
            'term_id' => (int) $row->term_id,
            'topic' => $row->topic,
            'level' => $row->level,
            'ratio' => max(0.0, (float) $row->ratio),
            'is_right' => (float) $row->ratio >= self::CLOSE_ENOUGH,
            'answered_at' => $row->answered_at,
        ], $rows);
    }

    /** @param list<object{ratio: float}> $answers */
    public static function percent(array $answers): int
    {
        return $answers === [] ? 0 : (int) round(array_sum(array_column($answers, 'ratio')) / count($answers) * 100);
    }

    /**
     * Ringkasan satu rentang waktu UTC. Soal yang diulang dihitung setiap kali dijawab.
     *
     * @return array{answered: int, percent: int, sessions: int}
     */
    public static function between(int $userId, string $from, string $to): array
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS answered, COUNT(DISTINCT t.id) AS sessions,
                    AVG(GREATEST(0, a.score / NULLIF((SELECT MAX(o.weight) FROM %i o WHERE o.question_id = a.question_id), 0))) AS ratio
             FROM %i t INNER JOIN %i a ON a.attempt_id = t.id
             WHERE t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0 AND a.answered_at >= %s AND a.answered_at < %s",
            Table::QuestionOptions->name(),
            Table::Attempts->name(),
            Table::AttemptAnswers->name(),
            $userId,
            $from,
            $to,
        ));

        return ['answered' => (int) $row->answered, 'percent' => (int) round((float) $row->ratio * 100), 'sessions' => (int) $row->sessions];
    }

    /**
     * Jumlah soal yang dijawab per tanggal menurut zona waktu situs, termasuk sesi yang masih berjalan.
     *
     * @return array<string, int> Contoh: ['2026-12-25' => 40].
     */
    public static function perDay(int $userId, int $days): array
    {
        global $wpdb;

        $offset = current_datetime()->getOffset();
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT DATE(a.answered_at + INTERVAL %d SECOND) AS date, COUNT(*) AS total
             FROM %i t INNER JOIN %i a ON a.attempt_id = t.id
             WHERE t.user_id = %d AND t.is_preview = 0 AND a.answered_at >= %s GROUP BY date',
            $offset,
            Table::Attempts->name(),
            Table::AttemptAnswers->name(),
            $userId,
            Time::now("-{$days} days"),
        ));

        return array_map(intval(...), array_column($rows, 'total', 'date'));
    }

    /** Hari belajar berturut-turut. Hari ini yang masih kosong belum memutus rangkaiannya. */
    public static function streak(int $userId): int
    {
        $active = self::perDay($userId, 400);
        $day = current_datetime();
        $streak = 0;

        if (! isset($active[$day->format('Y-m-d')])) {
            $day = $day->modify('-1 day');
        }

        while (isset($active[$day->format('Y-m-d')])) {
            ++$streak;
            $day = $day->modify('-1 day');
        }

        return $streak;
    }

    /** Rangkaian hari belajar terpanjang dalam 400 hari terakhir. */
    public static function longestStreak(int $userId): int
    {
        $dates = array_keys(self::perDay($userId, 400));
        sort($dates);
        $best = $run = 0;
        $previous = '';

        foreach ($dates as $date) {
            $run = $previous !== '' && new DateTimeImmutable($previous)->modify('+1 day')->format('Y-m-d') === $date ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $date;
        }

        return $best;
    }
}
