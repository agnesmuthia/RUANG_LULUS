<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Support\Time;

/** Paket simulasi beserta komposisi subtesnya. */
final class ExamRepository
{
    public static function find(int $id): ?object
    {
        global $wpdb;

        $exam = $id > 0
            ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Exams->name(), $id))
            : null;

        return $exam ? self::withSections([$exam])[0] : null;
    }

    /** @return list<object> */
    public static function all(): array
    {
        global $wpdb;

        return self::withSections($wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i ORDER BY FIELD(status, 'published', 'draft', 'archived'), id DESC",
            Table::Exams->name(),
        )));
    }

    /**
     * Simulasi terbit yang sedang dibuka atau dijadwalkan.
     *
     * @param list<int> $termIds Kosong berarti semua kategori.
     * @param bool $withDrafts Hanya untuk tim.
     * @return list<object>
     */
    public static function open(array $termIds = [], bool $withDrafts = false): array
    {
        global $wpdb;

        $statuses = $withDrafts ? "'published', 'draft'" : "'published'";
        $marks = implode(',', array_fill(0, count($termIds), '%d'));
        // Halaman subtes atau bidang juga menampilkan simulasi yang memakainya.
        $filter = $termIds === [] ? '' : " AND (term_id IN ({$marks}) OR id IN (SELECT exam_id FROM %i WHERE term_id IN ({$marks})))";
        $filterArgs = $termIds === [] ? [] : [...$termIds, Table::ExamSections->name(), ...$termIds];

        return self::withSections($wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status IN ({$statuses}) AND (ends_at IS NULL OR ends_at > %s){$filter}
             ORDER BY starts_at IS NULL DESC, starts_at, title",
            [Table::Exams->name(), Time::now(), ...$filterArgs],
        )));
    }

    /**
     * Simulasi terbit dengan ujian dan subtes yang sama yang belum bisa dibuka tingkat ini.
     *
     * @param list<int> $sectionTerms
     * @return list<object>
     */
    public static function lockedFor(int $termId, Tier $tier, array $sectionTerms): array
    {
        return array_values(array_filter(self::open([$termId]), static fn (object $exam): bool
            => $exam->packet !== '' && (int) $exam->min_tier > $tier->value
            && array_intersect($sectionTerms, array_column($exam->sections, 'term_id')) !== []));
    }

    /**
     * Paket yang seluruh atau separuh isinya hanya untuk tingkat lebih tinggi. Soalnya tidak boleh muncul di latihan tingkat ini.
     *
     * @return list<string>
     */
    public static function reservedPackets(Tier $tier): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare(
            "SELECT packet FROM %i WHERE packet <> '' AND status <> 'archived' GROUP BY packet HAVING MIN(IF(free_questions > 0, GREATEST(min_tier, %d), min_tier)) > %d",
            Table::Exams->name(),
            Tier::Premium->value,
            $tier->value,
        ));
    }

    /**
     * @param array<string, mixed> $data
     * @param list<array{term_id: int, question_count: int, passing_score: int|null}> $sections
     */
    public static function save(array $data, array $sections, int $id = 0): int
    {
        global $wpdb;

        $data += ['updated_at' => Time::now()];

        if ($id > 0) {
            $wpdb->update(Table::Exams->name(), $data, ['id' => $id]);
        } else {
            $wpdb->insert(Table::Exams->name(), $data + ['created_at' => Time::now()]);
            $id = (int) $wpdb->insert_id;
        }

        // Riwayat siswa menyimpan salinan komposisinya sendiri, jadi baris ini aman diganti.
        $wpdb->delete(Table::ExamSections->name(), ['exam_id' => $id]);

        foreach ($sections as $index => $section) {
            $wpdb->insert(Table::ExamSections->name(), [...$section, 'exam_id' => $id, 'position' => $index + 1]);
        }

        return $id;
    }

    /**
     * Subtes yang soalnya belum cukup.
     *
     * @param list<QuestionStatus> $statuses
     * @return list<string>
     */
    public static function shortages(object $exam, array $statuses): array
    {
        $shortages = [];

        foreach ($exam->sections as $section) {
            $available = self::countQuestions((int) $section->term_id, $statuses, $exam->packet);

            if ($available < $section->question_count) {
                $name = get_term((int) $section->term_id)->name ?? 'Subtes yang sudah dihapus';
                $shortages[] = "{$name}: butuh {$section->question_count}, tersedia {$available}";
            }
        }

        return $shortages;
    }

    /** @param list<QuestionStatus> $statuses */
    public static function countQuestions(int $termId, array $statuses, string $packet = ''): int
    {
        global $wpdb;

        $terms = QuestionRepository::termTree($termId);

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE term_id IN (' . implode(',', array_fill(0, count($terms), '%d')) . ')
             AND status IN (' . implode(',', array_fill(0, count($statuses), '%s')) . ") AND (%s = '' OR packet = %s)",
            [Table::Questions->name(), ...$terms, ...array_column($statuses, 'value'), $packet, $packet],
        ));
    }

    /**
     * @param list<object> $exams
     * @return list<object>
     */
    private static function withSections(array $exams): array
    {
        global $wpdb;

        foreach ($exams as $exam) {
            $exam->sections = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE exam_id = %d ORDER BY position',
                Table::ExamSections->name(),
                $exam->id,
            ));
            $exam->question_total = array_sum(array_column($exam->sections, 'question_count'));
        }

        return $exams;
    }
}
