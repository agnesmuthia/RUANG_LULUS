<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;

/** Daftar latihan yang benar-benar punya soal terbit, dikelompokkan per subtes. */
final class PracticeCatalog
{
    /**
     * @param int $within 0 berarti semua kategori.
     * @param int|null $userId Bila diisi, soal paket yang tidak bisa dibuka siswa ini tidak dihitung.
     * @return list<array{category: Category, exam: Category|null, total: int, topics: array<int, array{category: Category, total: int}>}>
     */
    public static function groups(int $within = 0, ?int $userId = null): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT term_id, packet, COUNT(*) AS total FROM %i WHERE status = 'published' GROUP BY term_id, packet",
            Table::Questions->name(),
        ));
        $groups = [];
        $reserved = [];
        $jobs = JobExams::termIds();

        foreach ($rows as $row) {
            $category = Catalog::find((int) $row->term_id);

            if ($category === null || in_array($category->id, $jobs, true)) {
                continue;
            }

            if ($userId !== null && $row->packet !== '') {
                $tier = MembershipAccess::tierFor($userId, $category->id);
                $reserved[$tier->value] ??= ExamRepository::reservedPackets($tier);

                if (in_array($row->packet, $reserved[$tier->value], true)) {
                    continue;
                }
            }

            $path = [...Catalog::ancestorsOf($category), $category];

            if ($within > 0 && ! array_any($path, static fn (Category $step): bool => $step->id === $within)) {
                continue;
            }

            // Ruang > ujian > subtes > materi. Soal yang menempel langsung di ujian memakai ujiannya sendiri.
            $subtest = $path[2] ?? $category;
            $groups[$subtest->id] ??= [
                'category' => $subtest,
                'exam' => isset($path[2]) ? $path[1] : null,
                'total' => 0,
                'topics' => [],
            ];
            $groups[$subtest->id]['total'] += (int) $row->total;

            if ($category->id !== $subtest->id) {
                $groups[$subtest->id]['topics'][$category->id] ??= ['category' => $category, 'total' => 0];
                $groups[$subtest->id]['topics'][$category->id]['total'] += (int) $row->total;
            }
        }

        usort($groups, static fn (array $a, array $b): int => $a['category']->order <=> $b['category']->order);

        return $groups;
    }
}
