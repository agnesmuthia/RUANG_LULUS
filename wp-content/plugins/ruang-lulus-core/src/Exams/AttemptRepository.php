<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\QuestionRepository;

/** Membaca pengerjaan siswa. */
final class AttemptRepository
{
    /** Hanya mengembalikan pengerjaan milik pengguna itu sendiri. */
    public static function findOwned(int $id, int $userId): ?object
    {
        global $wpdb;

        $attempt = $id > 0 && $userId > 0
            ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d AND user_id = %d', Table::Attempts->name(), $id, $userId))
            : null;

        if ($attempt) {
            $attempt->snapshot = json_decode((string) $attempt->snapshot, true) ?: ['title' => '', 'sections' => []];
        }

        return $attempt;
    }

    /** @param string $kind Latihan dengan tujuan berbeda, misalnya tes awal, tidak saling melanjutkan. */
    public static function runningId(int $userId, ?int $examId, int $termId, string $kind = ''): int
    {
        global $wpdb;

        $sql = "SELECT id FROM %i WHERE user_id = %d AND status = 'running' AND term_id = %d AND kind = %s AND exam_id "
            . ($examId === null ? 'IS NULL' : '= %d') . ' ORDER BY id DESC LIMIT 1';
        $args = [Table::Attempts->name(), $userId, $termId, $kind, ...($examId === null ? [] : [$examId])];

        return (int) $wpdb->get_var($wpdb->prepare($sql, $args));
    }

    /** @return list<object> Yang masih berjalan, untuk tombol "Lanjutkan". */
    public static function running(int $userId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, exam_id, term_id, deadline_at, snapshot FROM %i WHERE user_id = %d AND status = 'running' ORDER BY id DESC LIMIT 5",
            Table::Attempts->name(),
            $userId,
        ));

        foreach ($rows as $row) {
            $row->title = json_decode((string) $row->snapshot, true)['title'] ?? 'Latihan';
        }

        return $rows;
    }

    /**
     * Soal pada pengerjaan ini, sesuai urutan dan acakan pilihan yang dilihat siswa.
     *
     * @return list<array{answer: object, question: object}>
     */
    public static function items(int $attemptId): array
    {
        global $wpdb;

        $answers = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE attempt_id = %d ORDER BY position',
            Table::AttemptAnswers->name(),
            $attemptId,
        ));
        $startedAt = (string) $wpdb->get_var($wpdb->prepare('SELECT started_at FROM %i WHERE id = %d', Table::Attempts->name(), $attemptId));
        $questions = QuestionRepository::findManyAt(array_map(intval(...), array_column($answers, 'question_id')), $startedAt);
        $items = [];

        foreach ($answers as $answer) {
            $question = $questions[(int) $answer->question_id] ?? null;

            if ($question === null) {
                continue;
            }

            $order = array_flip(explode(',', $answer->option_order));
            usort($question->options, static fn (object $a, object $b): int
                => ($order[$a->id] ?? 99) <=> ($order[$b->id] ?? 99));
            $items[] = ['answer' => $answer, 'question' => $question];
        }

        return $items;
    }

    /** Jawaban yang sudah diisi siswa, atau null bila soalnya masih kosong. */
    public static function answered(int $attemptId, int $questionId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE attempt_id = %d AND question_id = %d AND answered_at IS NOT NULL',
            Table::AttemptAnswers->name(),
            $attemptId,
            $questionId,
        ));
    }

    /** @return array<int, object{score: string, max_score: string, correct: string, graded: string, answered: string, total: string}> */
    public static function sectionScores(int $attemptId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT a.section_term_id, SUM(a.score) AS score, SUM(m.best) AS max_score, SUM(a.is_correct = 1) AS correct,
                    COUNT(a.is_correct) AS graded, COUNT(a.answered_at) AS answered, COUNT(*) AS total
             FROM %i a INNER JOIN (SELECT question_id, MAX(weight) AS best FROM %i GROUP BY question_id) m ON m.question_id = a.question_id
             WHERE a.attempt_id = %d GROUP BY a.section_term_id',
            Table::AttemptAnswers->name(),
            Table::QuestionOptions->name(),
            $attemptId,
        ));

        return array_combine(array_map(intval(...), array_column($rows, 'section_term_id')), $rows);
    }
}
