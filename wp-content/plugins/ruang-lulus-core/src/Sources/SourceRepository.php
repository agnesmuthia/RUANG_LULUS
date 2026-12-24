<?php

declare(strict_types=1);

namespace RuangLulus\Core\Sources;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/** Daftar sumber resmi. Pengunjung hanya melihat sumber yang sudah diperiksa manusia. */
final class SourceRepository
{
    /** @return list<object> Yang belum diperiksa tampil paling atas. */
    public static function all(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i ORDER BY needs_update DESC, checked_at IS NOT NULL, checked_at, name',
            Table::Sources->name(),
        ));
    }

    public static function find(int $id): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Sources->name(), $id));
    }

    /** @return list<object> Sumber kategori ini dan induknya, misalnya sumber CPNS juga tampil di TIU. */
    public static function publicFor(Category $category): array
    {
        global $wpdb;

        $ids = [$category->id, ...array_map(
            static fn (Category $ancestor): int => $ancestor->id,
            Catalog::ancestorsOf($category),
        )];
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE checked_at IS NOT NULL AND term_id IN ({$placeholders}) ORDER BY name",
            [Table::Sources->name(), ...$ids],
        ));
    }

    /** @param array{term_id: int, name: string, url: string, note: string} $data */
    public static function save(array $data, int $id = 0): int
    {
        global $wpdb;

        if ($id > 0) {
            $urlChanged = self::find($id)?->url !== $data['url'];
            // Alamat baru harus diperiksa ulang sebelum tampil ke pengunjung.
            $wpdb->update(
                Table::Sources->name(),
                $data + ($urlChanged ? ['checked_at' => null, 'checked_by' => 0] : []),
                ['id' => $id],
            );

            return $id;
        }

        $wpdb->insert(Table::Sources->name(), $data + ['created_at' => Time::now()]);

        return (int) $wpdb->insert_id;
    }

    public static function markChecked(int $id): void
    {
        global $wpdb;

        $wpdb->update(
            Table::Sources->name(),
            ['checked_at' => Time::now(), 'checked_by' => get_current_user_id(), 'needs_update' => 0],
            ['id' => $id],
        );
    }

    public static function markNeedsUpdate(int $id): void
    {
        global $wpdb;

        $wpdb->update(Table::Sources->name(), ['needs_update' => 1], ['id' => $id]);
    }

    public static function delete(int $id): void
    {
        global $wpdb;

        $wpdb->delete(Table::Sources->name(), ['id' => $id]);
    }

    public static function needsReview(object $source): bool
    {
        return $source->needs_update
            || $source->checked_at === null
            || $source->checked_at < self::reviewLimit();
    }

    public static function countNeedingReview(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE needs_update = 1 OR checked_at IS NULL OR checked_at < %s',
            Table::Sources->name(),
            self::reviewLimit(),
        ));
    }

    private static function reviewLimit(): string
    {
        return Time::now('-' . Settings::get('source_review_days') . ' days');
    }
}
