<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/**
 * Satu-satunya tempat yang membaca dan menulis tabel soal.
 *
 * @phpstan-type Option array{body: string, image_id: int|null, weight: int}
 */
final class QuestionRepository
{
    public const int PER_PAGE = 25;

    /** Soal beserta pilihannya pada properti options. */
    public static function find(int $id): ?object
    {
        return $id > 0 ? self::findMany([$id])[$id] ?? null : null;
    }

    /**
     * @param list<int> $ids
     * @return array<int, object>
     */
    public static function findMany(array $ids): array
    {
        global $wpdb;

        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '%d'));
        $questions = [];

        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE id IN ({$in})", [Table::Questions->name(), ...$ids])) as $row) {
            $row->options = [];
            $questions[(int) $row->id] = $row;
        }

        $options = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE question_id IN ({$in}) ORDER BY question_id, position",
            [Table::QuestionOptions->name(), ...$ids],
        ));

        foreach ($options as $option) {
            if (isset($questions[(int) $option->question_id])) {
                $questions[(int) $option->question_id]->options[] = $option;
            }
        }

        return $questions;
    }

    /**
     * Soal seperti saat sebuah sesi dimulai. Soal yang diganti sesudahnya diambil dari riwayat perubahannya,
     * supaya sesi yang berjalan dan hasil lama tetap cocok dengan yang dikerjakan siswa.
     *
     * @param list<int> $ids
     * @return array<int, object>
     */
    public static function findManyAt(array $ids, string $time): array
    {
        return self::earlierVersions($ids, $time) + self::findMany($ids);
    }

    /**
     * Hanya soal yang tersimpan ulang sesudah waktu itu.
     *
     * @param list<int> $ids
     * @return array<int, object>
     */
    public static function earlierVersions(array $ids, string $time): array
    {
        global $wpdb;

        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.question_id, r.snapshot FROM %i r INNER JOIN (
                SELECT MAX(v.id) AS id FROM %i v INNER JOIN %i q ON q.id = v.question_id AND q.updated_at > %s
                WHERE v.question_id IN ({$in}) AND v.created_at <= %s GROUP BY v.question_id
             ) latest ON latest.id = r.id",
            [Table::QuestionRevisions->name(), Table::QuestionRevisions->name(), Table::Questions->name(), $time, ...$ids, $time],
        ));

        return array_filter(array_map(
            static fn (string $snapshot): ?object => json_decode($snapshot),
            array_column($rows, 'snapshot', 'question_id'),
        ));
    }

    public static function idByCode(string $code): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE code = %s', Table::Questions->name(), $code));
    }

    /**
     * @param array{term_id?: int, level?: string, status?: string, packet?: string, search?: string} $filters
     * @return array{items: list<object>, total: int}
     */
    public static function search(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        global $wpdb;

        [$where, $args] = self::where($filters);
        $table = Table::Questions->name();

        return [
            'items' => $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM %i WHERE {$where} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d",
                [$table, ...$args, $perPage, max(0, $page - 1) * $perPage],
            )),
            'total' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$where}", [$table, ...$args])),
        ];
    }

    /**
     * @param array{term_id?: int, level?: string, status?: string, packet?: string, search?: string} $filters
     * @return list<int>
     */
    public static function ids(array $filters): array
    {
        global $wpdb;

        [$where, $args] = self::where($filters);

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE {$where} ORDER BY code",
            [Table::Questions->name(), ...$args],
        )));
    }

    /** @return list<string> Penanda paket yang sudah dipakai. */
    public static function packets(): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare("SELECT DISTINCT packet FROM %i WHERE packet <> '' ORDER BY packet", Table::Questions->name()));
    }

    /** @return list<array{packet: string, term_id: string}> Paket yang masih punya soal menunggu tinjauan atau penerbitan. */
    public static function waitingPackets(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT packet, term_id FROM %i WHERE packet <> '' AND status IN (%s, %s) ORDER BY packet",
            Table::Questions->name(),
            QuestionStatus::InReview->value,
            QuestionStatus::Verified->value,
        ), ARRAY_A);
    }

    /** @return array<string, int> Jumlah soal per status. */
    public static function countByStatus(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT status, COUNT(*) AS total FROM %i GROUP BY status',
            Table::Questions->name(),
        ));

        return array_map(intval(...), array_column($rows, 'total', 'status'));
    }

    /**
     * Pilihan lama diperbarui di tempat, bukan dihapus lalu dibuat ulang,
     * supaya jawaban siswa yang sudah tersimpan tetap menunjuk pilihan yang sama.
     *
     * @param array<string, mixed> $data Sudah lolos QuestionValidator.
     */
    public static function save(array $data, int $id = 0): int
    {
        global $wpdb;

        $options = $data['options'];
        unset($data['options']);
        $data += ['updated_at' => Time::now()];

        if ($id > 0) {
            $wpdb->update(Table::Questions->name(), $data, ['id' => $id]);
        } else {
            $wpdb->insert(Table::Questions->name(), $data + [
                'created_at' => Time::now(),
                'created_by' => get_current_user_id(),
            ]);
            $id = (int) $wpdb->insert_id;
        }

        $table = Table::QuestionOptions->name();
        $existing = $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE question_id = %d ORDER BY position', $table, $id));

        foreach ($options as $index => $option) {
            $row = [...$option, 'question_id' => $id, 'position' => $index + 1];
            isset($existing[$index])
                ? $wpdb->update($table, $row, ['id' => $existing[$index]])
                : $wpdb->insert($table, $row);
        }

        foreach (array_slice($existing, count($options)) as $surplus) {
            $wpdb->delete($table, ['id' => $surplus]);
        }

        return $id;
    }

    /** @param array<string, mixed> $data */
    public static function update(int $id, array $data): void
    {
        global $wpdb;

        $wpdb->update(Table::Questions->name(), $data + ['updated_at' => Time::now()], ['id' => $id]);
    }

    public static function recordRevision(int $id, string $action): void
    {
        global $wpdb;

        $wpdb->insert(Table::QuestionRevisions->name(), [
            'question_id' => $id,
            'editor_id' => get_current_user_id(),
            'action' => $action,
            'snapshot' => wp_json_encode(self::find($id)),
            'created_at' => Time::now(),
        ]);
    }

    /** @return list<object> */
    public static function revisions(int $id, int $limit = 10): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT id, editor_id, action, created_at FROM %i WHERE question_id = %d ORDER BY id DESC LIMIT %d',
            Table::QuestionRevisions->name(),
            $id,
            $limit,
        ));
    }

    /** @return list<int> Kategori ini beserta semua turunannya. */
    public static function termTree(int $termId): array
    {
        $children = get_term_children($termId, CategoryTaxonomy::NAME);

        return [$termId, ...(is_array($children) ? array_map(intval(...), $children) : [])];
    }

    /**
     * @param array{term_id?: int, level?: string, status?: string, packet?: string, search?: string} $filters
     * @return array{string, list<int|string>}
     */
    private static function where(array $filters): array
    {
        global $wpdb;

        $where = ['1 = 1'];
        $args = [];

        if (($filters['term_id'] ?? 0) > 0) {
            $terms = self::termTree($filters['term_id']);
            $where[] = 'term_id IN (' . implode(',', array_fill(0, count($terms), '%d')) . ')';
            $args = [...$args, ...$terms];
        }

        foreach (['level', 'status', 'packet'] as $column) {
            if (($filters[$column] ?? '') !== '') {
                $where[] = "{$column} = %s";
                $args[] = $filters[$column];
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $like = '%' . $wpdb->esc_like($filters['search']) . '%';
            $where[] = '(code LIKE %s OR body LIKE %s OR topic LIKE %s OR indicator LIKE %s)';
            $args = [...$args, $like, $like, $like, $like];
        }

        return [implode(' AND ', $where), $args];
    }
}
