<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Questions\QuestionRepository;

/** Soal terbit yang boleh dipakai untuk latihan pilihan sistem, sesuai langganan siswa. */
final class QuestionPool
{
    /**
     * @param list<int>|null $only Batasi ke soal ini. Soal SKB hanya ikut bila disebut di sini.
     * @return list<object{id: string, term_id: string, level: string}> Urutannya acak.
     */
    public static function rows(int $userId, int $examId, ?array $only = null): array
    {
        global $wpdb;

        if ($only === []) {
            return [];
        }

        $marks = static fn (array $items, string $type): string => implode(',', array_fill(0, count($items), $type));
        $terms = array_map(intval(...), QuestionRepository::termTree($examId));
        $terms = $only === null ? array_values(array_diff($terms, JobExams::termIds())) : $terms;
        $reserved = ExamRepository::reservedPackets(MembershipAccess::tierFor($userId, $examId)) ?: ['-'];
        $filter = $only === null ? '' : " AND id IN ({$marks($only, '%d')})";

        return $terms === [] ? [] : $wpdb->get_results($wpdb->prepare(
            "SELECT id, term_id, level FROM %i WHERE status = 'published' AND term_id IN ({$marks($terms, '%d')})
             AND packet NOT IN ({$marks($reserved, '%s')}){$filter} ORDER BY RAND()",
            [Table::Questions->name(), ...$terms, ...$reserved, ...($only ?? [])],
        ));
    }

    /**
     * Mengambil soal bergiliran dari setiap subtes, lalu dari setiap materi di dalamnya, supaya semuanya terwakili.
     *
     * @return list<int>
     */
    public static function spread(int $userId, int $examId, int $limit): array
    {
        $groups = [];

        foreach (self::rows($userId, $examId) as $row) {
            $groups[Catalog::subtestOf((int) $row->term_id)->id ?? $examId][$row->term_id][] = (int) $row->id;
        }

        // Dari [subtes => [materi => soal]] menjadi [subtes => soal], materinya berselang-seling.
        return array_slice(self::alternate(array_map(self::alternate(...), $groups)), 0, $limit);
    }

    /**
     * @param array<int|string, list<int>> $lists
     * @return list<int>
     */
    private static function alternate(array $lists): array
    {
        $mixed = [];

        for ($index = 0; ($row = array_filter(array_map(static fn (array $list): ?int => $list[$index] ?? null, $lists))) !== []; ++$index) {
            $mixed = [...$mixed, ...array_values($row)];
        }

        return $mixed;
    }
}
