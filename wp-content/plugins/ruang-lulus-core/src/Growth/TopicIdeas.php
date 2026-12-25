<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Knowledge\Lessons;

/** Topik ujian yang belum punya materi terbit, disusun menjadi kata kunci yang bisa ditulis berikutnya. */
final class TopicIdeas
{
    private const int LIMIT = 12;

    /** @return list<array{phrase: string, exam: string, impressions: int}> Ujian yang sudah dibuka dan topik yang sudah dicari orang lebih dulu. */
    public static function next(): array
    {
        $ideas = [];

        foreach (Lessons::exams() as $exam) {
            foreach (Lessons::outline($exam) as ['category' => $field, 'lessons' => $lessons, 'topics' => $topics]) {
                // Bidang tanpa submateri, seperti TKP, adalah topiknya sendiri.
                foreach ($topics === [] && $lessons === [] ? [$field] : $topics as $topic) {
                    $ideas[] = [
                        'phrase' => self::phrase($topic, $field, $exam),
                        'exam' => $exam->name,
                        'impressions' => SearchQueries::impressionsFor("{$topic->name} {$exam->name}"),
                        'isOpen' => $exam->status === CategoryStatus::Open,
                    ];
                }
            }
        }

        usort($ideas, static fn (array $a, array $b): int => [$b['isOpen'], $b['impressions']] <=> [$a['isOpen'], $a['impressions']]);

        return array_map(
            static fn (array $idea): array => array_diff_key($idea, ['isOpen' => true]),
            array_slice($ideas, 0, self::LIMIT),
        );
    }

    /** Misalnya "materi Verbal TIU CPNS". */
    private static function phrase(Category $topic, Category $field, Category $exam): string
    {
        return 'materi ' . implode(' ', array_unique(array_filter([$topic->name, $field->id === $exam->id ? '' : $field->name, $exam->name])));
    }
}
