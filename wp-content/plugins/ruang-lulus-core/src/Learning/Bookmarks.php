<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/** Soal yang disimpan siswa untuk dipelajari lagi. Hanya soal yang pernah ia kerjakan yang bisa disimpan. */
final class Bookmarks
{
    public const int PER_PAGE = 20;

    public static function save(int $userId, int $questionId): void
    {
        global $wpdb;

        $termId = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT q.term_id FROM %i q WHERE q.id = %d AND EXISTS (
                SELECT 1 FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
                WHERE a.question_id = q.id AND t.user_id = %d AND (t.open_count IS NULL OR a.position <= t.open_count))',
            Table::Questions->name(),
            $questionId,
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
        ));
        $termId > 0 || throw new ExamError('Soal ini belum pernah kamu kerjakan.');

        $limit = (int) Settings::get('free_bookmarks');

        if (! MembershipAccess::can($userId, $termId, Tier::Premium) && self::count($userId) >= $limit) {
            throw new ExamError($limit === 0 ? 'Menyimpan soal tersedia untuk Premium.' : "Akun gratis bisa menyimpan {$limit} soal. Hapus salah satunya, atau pilih Premium.");
        }

        $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO %i (user_id, question_id, created_at) VALUES (%d, %d, %s)',
            Table::Bookmarks->name(),
            $userId,
            $questionId,
            Time::now(),
        ));
    }

    public static function remove(int $userId, int $questionId): void
    {
        global $wpdb;

        $wpdb->delete(Table::Bookmarks->name(), ['user_id' => $userId, 'question_id' => $questionId]);
    }

    public static function count(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d', Table::Bookmarks->name(), $userId));
    }

    /** @return list<int> Semua soal tersimpan, yang terbaru lebih dulu. 0 berarti semua ujian. */
    public static function ids(int $userId, int $examId = 0): array
    {
        global $wpdb;

        $terms = $examId === 0 ? [] : array_map(intval(...), QuestionRepository::termTree($examId));
        $filter = $terms === [] ? '' : ' AND q.term_id IN (' . implode(',', array_fill(0, count($terms), '%d')) . ')';

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT b.question_id FROM %i b INNER JOIN %i q ON q.id = b.question_id WHERE b.user_id = %d{$filter} ORDER BY b.created_at DESC, b.question_id DESC",
            Table::Bookmarks->name(),
            Table::Questions->name(),
            $userId,
            ...$terms,
        )));
    }

    /**
     * Soal yang kuncinya sudah boleh dilihat siswa. Soal di simulasi yang masih berjalan tetap tertutup.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function revealed(int $userId, array $ids): array
    {
        global $wpdb;

        if ($ids === []) {
            return [];
        }

        $marks = implode(',', array_fill(0, count($ids), '%d'));
        $open = $wpdb->get_results($wpdb->prepare(
            "SELECT a.question_id, MAX(t.status = 'submitted' OR (t.exam_id IS NULL AND a.answered_at IS NOT NULL)) AS seen,
                    MAX(t.status = 'running' AND (t.exam_id IS NOT NULL OR a.answered_at IS NULL)) AS busy
             FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND a.question_id IN ({$marks}) GROUP BY a.question_id HAVING seen = 1 AND busy = 0",
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
            ...$ids,
        ));

        return array_map(intval(...), array_column($open, 'question_id'));
    }
}
