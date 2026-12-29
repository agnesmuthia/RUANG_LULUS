<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Questions\QuestionRepository;

/** Paket soal SKB per mata pelajaran guru atau per jabatan. Terpisah dari paket SKD, dan soalnya tidak pernah dipakai untuk latihan singkat. */
final class JobExams
{
    /** @return list<int> SKB dan semua kategori di bawahnya. */
    public static function termIds(): array
    {
        $root = JobLessons::rootId();

        return $root === 0 ? [] : array_map(intval(...), QuestionRepository::termTree($root));
    }

    /** @return list<object> Paket SKB yang sudah terbit. */
    public static function published(): array
    {
        $termIds = self::termIds();

        return $termIds === [] ? [] : self::sort(ExamRepository::open($termIds));
    }

    /**
     * Paket milik satu mata pelajaran, atau semua paket di bawah SKB dan jabatannya.
     *
     * @param bool $isTeam Tim juga melihat draf, asalkan soalnya sudah diimpor.
     * @return list<object>
     */
    public static function of(Category $category, bool $isTeam = false): array
    {
        $exams = array_filter(
            ExamRepository::open($termIds = array_map(intval(...), QuestionRepository::termTree($category->id)), withDrafts: $isTeam),
            static fn (object $exam): bool => in_array((int) $exam->term_id, $termIds, true),
        );
        $packets = $isTeam ? QuestionRepository::packets() : [];

        return self::sort(array_filter($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Published->value
            || $exam->packet === '' || in_array($exam->packet, $packets, true)));
    }

    /** @return list<Category> Mata pelajaran guru dan jabatan lain yang sudah punya paket terbit. */
    public static function subjects(): array
    {
        $ids = array_unique(array_map(intval(...), array_column(self::published(), 'term_id')));

        return array_values(array_filter(array_map(Catalog::find(...), $ids)));
    }

    /** @param array<int, object> $exams @return list<object> */
    private static function sort(array $exams): array
    {
        usort($exams, static fn (object $a, object $b): int => strnatcmp($a->title, $b->title));

        return $exams;
    }
}
