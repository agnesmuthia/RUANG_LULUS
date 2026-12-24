<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;

/**
 * Simulasi singkat yang langsung tampil di halaman ujian, tanpa masuk.
 * Soalnya selalu dari paket yang sepenuhnya gratis, dan pilihannya tetap supaya server tahu persis soal mana yang boleh dibuka.
 * Semua subtes dikerjakan dalam satu rangkaian dengan satu batas waktu.
 */
final class QuickTry
{
    public const int PER_SECTION = 15;

    /** Paket gratis milik ujian ini. Tim juga mendapat paket yang masih draf, supaya bisa mencobanya sebelum terbit. */
    public static function examFor(int $termId): ?object
    {
        $exams = ExamRepository::open([$termId], withDrafts: Capability::ManageQuestions->allowed());

        return array_find($exams, static fn (object $exam): bool => (int) $exam->term_id === $termId && self::isEligible($exam));
    }

    /** @return list<array{id: int, name: string, questions: list<object>}> Subtes tanpa soal tidak ikut. */
    public static function sections(object $exam): array
    {
        $sections = [];

        foreach ($exam->sections as $section) {
            $ids = self::pick($exam, (int) $section->term_id, min(self::PER_SECTION, (int) $section->question_count));

            if ($ids !== []) {
                $questions = QuestionRepository::findMany($ids);
                $sections[] = [
                    'id' => (int) $section->term_id,
                    'name' => wp_specialchars_decode(get_term((int) $section->term_id)->name),
                    'questions' => array_map(static fn (int $id): object => $questions[$id], $ids),
                ];
            }
        }

        return $sections;
    }

    /** Sebanding dengan paket lengkapnya, dibulatkan ke 5 menit. Contoh: 100 menit untuk 110 soal menjadi 40 menit untuk 45 soal. */
    public static function minutes(object $exam, int $questions): int
    {
        $all = max(1, array_sum(array_map(intval(...), array_column($exam->sections, 'question_count'))));

        return max(5, (int) round($exam->duration_minutes * $questions / $all / 5) * 5);
    }

    private static function isEligible(object $exam): bool
    {
        return $exam->packet !== '' && (int) $exam->min_tier === Tier::Free->value && (int) $exam->free_questions === 0
            && ($exam->starts_at === null || $exam->starts_at <= current_time('mysql', true));
    }

    /** @return list<int> Topiknya digilir, supaya contohnya mewakili seluruh subtes. */
    private static function pick(object $exam, int $termId, int $limit): array
    {
        global $wpdb;

        $terms = QuestionRepository::termTree($termId);
        $statuses = array_column($exam->status === ExamStatus::Published->value
            ? [QuestionStatus::Published]
            : [QuestionStatus::InReview, QuestionStatus::Verified, QuestionStatus::Published], 'value');
        $marks = static fn (array $items, string $type): string => implode(',', array_fill(0, count($items), $type));

        $ids = array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM (
                SELECT id, ROW_NUMBER() OVER (PARTITION BY topic ORDER BY id) AS turn FROM %i
                WHERE packet = %s AND term_id IN ({$marks($terms, '%d')}) AND status IN ({$marks($statuses, '%s')})
             ) q ORDER BY turn, id LIMIT %d",
            [Table::Questions->name(), $exam->packet, ...$terms, ...$statuses, $limit],
        )));
        sort($ids);

        return $ids;
    }
}
