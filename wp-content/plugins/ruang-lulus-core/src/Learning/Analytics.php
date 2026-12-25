<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\QuestionRepository;

/** Analisis belajar satu ujian, dihitung dari AnswerHistory. */
final class Analytics
{
    /** @return list<Category> Ujian yang pernah dikerjakan siswa, yang terakhir lebih dulu. */
    public static function exams(int $userId): array
    {
        global $wpdb;

        $terms = $wpdb->get_col($wpdb->prepare(
            "SELECT term_id FROM %i WHERE user_id = %d AND status = 'submitted' AND is_preview = 0 GROUP BY term_id ORDER BY MAX(id) DESC",
            Table::Attempts->name(),
            $userId,
        ));
        $exams = [];

        foreach ($terms as $termId) {
            $exam = Catalog::examOf((int) $termId);
            $exam === null || $exams[$exam->id] ??= $exam;
        }

        return array_values($exams);
    }

    /**
     * Penguasaan setiap materi, dikelompokkan per subtes.
     *
     * @param list<object> $answers Dari AnswerHistory::latest().
     * @return list<array{category: Category, percent: int, answered: int, level: MasteryLevel, topics: list<array{category: Category, percent: int, answered: int, level: MasteryLevel}>}>
     */
    public static function mastery(array $answers): array
    {
        $groups = [];

        foreach ($answers as $answer) {
            $category = Catalog::find($answer->term_id);

            if ($category !== null) {
                $groups[(Catalog::subtestOf($category->id) ?? $category)->id][$category->id][] = $answer;
            }
        }

        $summarize = static function (int $termId, array $answers): array {
            $percent = AnswerHistory::percent($answers);

            return [
                'category' => Catalog::find($termId),
                'percent' => $percent,
                'answered' => count($answers),
                'level' => MasteryLevel::of($percent, count($answers)),
            ];
        };
        $result = [];

        foreach ($groups as $subtestId => $topics) {
            $rows = array_map($summarize, array_keys($topics), $topics);
            // Yang paling perlu diperkuat di atas. Yang datanya sedikit di bawah, karena angkanya belum bisa dipegang.
            usort($rows, static fn (array $a, array $b): int => [$a['level'] === MasteryLevel::Unknown, $a['percent']] <=> [$b['level'] === MasteryLevel::Unknown, $b['percent']]);
            $result[] = $summarize($subtestId, array_merge(...$topics)) + ['topics' => $rows];
        }

        usort($result, static fn (array $a, array $b): int => [$a['category']->order, $a['category']->name] <=> [$b['category']->order, $b['category']->name]);

        return $result;
    }

    /**
     * Materi kisi-kisi dengan jawaban belum tepat terbanyak.
     *
     * @param list<object> $answers
     * @return list<array{name: string, wrong: int, total: int}>
     */
    public static function mistakes(array $answers, int $limit = 5): array
    {
        $topics = [];

        foreach ($answers as $answer) {
            $name = $answer->topic !== '' ? $answer->topic : Catalog::find($answer->term_id)->name ?? 'Lainnya';
            $topics[$name] ??= ['name' => $name, 'wrong' => 0, 'total' => 0];
            ++$topics[$name]['total'];
            $topics[$name]['wrong'] += (int) ! $answer->is_right;
        }

        $topics = array_filter($topics, static fn (array $topic): bool => $topic['wrong'] > 0);
        usort($topics, static fn (array $a, array $b): int => [$b['wrong'], $a['total']] <=> [$a['wrong'], $b['total']]);

        return array_slice($topics, 0, $limit);
    }

    /**
     * Rata-rata waktu per soal di simulasi, dari jarak antara dua jawaban. Jeda lebih dari sepuluh menit tidak dihitung.
     *
     * @return array{allowed: int, sections: list<array{name: string, seconds: int}>}
     */
    public static function pace(int $userId, int $examId): array
    {
        global $wpdb;

        $terms = array_map(intval(...), QuestionRepository::termTree($examId));
        $marks = implode(',', array_fill(0, count($terms), '%d'));
        $scope = "t.user_id = %d AND t.status = 'submitted' AND t.is_preview = 0 AND t.exam_id IS NOT NULL AND t.term_id IN ({$marks})";
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT g.section_term_id, AVG(g.seconds) AS seconds FROM (
                SELECT a.section_term_id, TIMESTAMPDIFF(SECOND,
                    COALESCE(LAG(a.answered_at) OVER (PARTITION BY a.attempt_id ORDER BY a.answered_at, a.position), t.started_at), a.answered_at) AS seconds
                FROM %i t INNER JOIN %i a ON a.attempt_id = t.id WHERE {$scope} AND a.answered_at IS NOT NULL
             ) g WHERE g.seconds BETWEEN 1 AND 600 GROUP BY g.section_term_id",
            Table::Attempts->name(),
            Table::AttemptAnswers->name(),
            $userId,
            ...$terms,
        ));
        $allowed = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(TIMESTAMPDIFF(SECOND, t.started_at, t.deadline_at) / t.question_count) FROM %i t WHERE {$scope} AND t.question_count > 0",
            Table::Attempts->name(),
            $userId,
            ...$terms,
        ));

        return [
            'allowed' => (int) round((float) $allowed),
            'sections' => array_map(static fn (object $row): array => [
                'name' => Catalog::find((int) $row->section_term_id)->name ?? 'Lainnya',
                'seconds' => (int) round((float) $row->seconds),
            ], $rows),
        ];
    }
}
