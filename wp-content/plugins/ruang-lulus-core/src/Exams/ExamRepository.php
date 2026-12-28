<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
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
            "SELECT * FROM %i ORDER BY FIELD(status, 'published', 'draft', 'archived'), term_id, packet, id",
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
     * Nomor paket menjadi teks singkat. Contoh: [2, 3, 4] menjadi "Paket 2 sampai 4", dan [2, 5] menjadi "Paket 2 dan 5".
     *
     * @param list<object> $exams
     */
    public static function packageRange(array $exams): string
    {
        $numbers = array_values(array_filter(array_map(
            static fn (object $exam): int => preg_match('/Paket (\d+)$/u', $exam->title, $match) === 1 ? (int) $match[1] : 0,
            $exams,
        )));
        sort($numbers);

        return match (true) {
            $numbers === [] => '',
            count($numbers) > 2 && end($numbers) - $numbers[0] === count($numbers) - 1 => "Paket {$numbers[0]} sampai " . end($numbers),
            default => 'Paket ' . self::join($numbers),
        };
    }

    /** Jenis paket di dalam satu ujian. Contoh: "Simulasi PPPK Guru Paket 2" menjadi "PPPK Guru". */
    public static function series(object $exam): string
    {
        return (string) preg_replace(['/^Simulasi\s+/u', '/\s*Paket \d+$/u'], '', $exam->title);
    }

    /**
     * Paket yang didapat satu tingkat pada setiap ujian, termasuk paket dari tingkat di bawahnya. Paket SKB tidak dihitung.
     * CPNS selalu pertama. Ujian lain baru disebut setelah ada paketnya yang terbit.
     *
     * @return array<string, array{total: int, opened: int, ready: string, coming: string}> Contoh kunci: "CPNS".
     */
    public static function packetsByExam(Tier $tier): array
    {
        $groups = [];
        $jobs = JobExams::termIds();

        foreach (self::open(withDrafts: true) as $exam) {
            $category = Catalog::examOf((int) $exam->term_id);

            if ($category !== null && $exam->packet !== '' && (int) $exam->min_tier <= $tier->value && ! in_array((int) $exam->term_id, $jobs, true)) {
                $groups[$category->name][] = $exam;
            }
        }

        $isReady = static fn (object $exam): bool => $exam->status === ExamStatus::Published->value;
        $summaries = array_map(static function (array $exams) use ($isReady): array {
            $ready = array_filter($exams, $isReady);
            // Nomor paket hanya jelas bila ujiannya punya satu jenis paket.
            $isSingle = count(array_unique(array_map(self::series(...), $exams))) === 1;

            return [
                'total' => count($exams),
                'opened' => count($ready),
                'ready' => $isSingle ? self::packageRange($ready) : '',
                'coming' => $isSingle ? self::packageRange(array_filter($exams, static fn (object $exam): bool => ! $isReady($exam))) : '',
            ];
        }, $groups);
        $summaries = array_filter($summaries, static fn (array $summary, string $name): bool => $name === 'CPNS' || $summary['opened'] > 0, ARRAY_FILTER_USE_BOTH);

        return array_intersect_key(['CPNS' => []], $summaries) === [] ? $summaries : ['CPNS' => $summaries['CPNS']] + $summaries;
    }

    /** Hanya bila judulnya belum diubah pengelola. */
    public static function rename(string $packet, string $from, string $to): void
    {
        global $wpdb;

        $wpdb->update(Table::Exams->name(), ['title' => $to, 'updated_at' => Time::now()], ['packet' => $packet, 'title' => $from]);
    }

    /** @param list<string> $packets Hanya paket yang tingkatnya masih $from yang diubah. */
    public static function lowerTier(array $packets, Tier $from, Tier $to): void
    {
        global $wpdb;

        $marks = implode(',', array_fill(0, count($packets), '%s'));
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET min_tier = %d, updated_at = %s WHERE min_tier = %d AND packet IN ({$marks})",
            [Table::Exams->name(), $to->value, Time::now(), $from->value, ...$packets],
        ));
    }

    /** @param list<int|string> $items */
    public static function join(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? (string) $last : implode(', ', $items) . (count($items) > 1 ? ',' : '') . " dan {$last}";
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
     * Hanya paket dari tingkat terdekat berikutnya: akun gratis ditawari Premium, member Premium ditawari Pro.
     *
     * @param list<int> $sectionTerms
     * @return list<object>
     */
    public static function nextLockedFor(int $termId, Tier $tier, array $sectionTerms): array
    {
        $locked = self::lockedFor($termId, $tier, $sectionTerms);
        $next = min(array_map(intval(...), array_column($locked, 'min_tier')) ?: [0]);

        return array_values(array_filter($locked, static fn (object $exam): bool => (int) $exam->min_tier === $next));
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

        CategoryOpening::open($id);

        return $id;
    }

    public static function setStatus(int $id, ExamStatus $status): void
    {
        global $wpdb;

        $wpdb->update(Table::Exams->name(), ['status' => $status->value, 'updated_at' => Time::now()], ['id' => $id]);
        CategoryOpening::open($id);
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
