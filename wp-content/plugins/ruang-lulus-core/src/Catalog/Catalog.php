<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

/** Membaca kategori ujian. Kategori tersembunyi beserta turunannya tidak pernah dikembalikan. */
final class Catalog
{
    /** @var array<int, Category>|null */
    private static ?array $visible = null;

    public static function register(): void
    {
        foreach (['created', 'edited', 'delete'] as $event) {
            add_action("{$event}_" . CategoryTaxonomy::NAME, self::forget(...));
        }
    }

    public static function forget(): void
    {
        self::$visible = null;
    }

    public static function find(int $id): ?Category
    {
        return self::visible()[$id] ?? null;
    }

    /** @return list<Category> Semua ruang utama. */
    public static function rooms(): array
    {
        return self::childrenOf(0);
    }

    /** @return list<Category> */
    public static function childrenOf(int $parentId): array
    {
        return array_values(array_filter(
            self::visible(),
            static fn (Category $category): bool => $category->parentId === $parentId,
        ));
    }

    /** @return list<Category> Ujian pada tingkat kedua, misalnya CPNS atau LPDP. */
    public static function exams(): array
    {
        return array_merge(...array_map(
            static fn (Category $room): array => self::childrenOf($room->id),
            self::rooms(),
        ));
    }

    /** Ujian yang memuat kategori ini: TWK menghasilkan CPNS, OSN-K menghasilkan OSN SMA. */
    public static function examOf(int $id): ?Category
    {
        $category = self::find($id);

        return $category === null ? null : [...self::ancestorsOf($category), $category][1] ?? null;
    }

    /** Subtes yang memuat kategori ini, misalnya TWK untuk Pancasila. Null bila kategorinya ujian atau ruang. */
    public static function subtestOf(int $id): ?Category
    {
        $category = self::find($id);

        return $category === null ? null : [...self::ancestorsOf($category), $category][2] ?? null;
    }

    /** @return list<Category> Dari ruang utama sampai induk langsung. */
    public static function ancestorsOf(Category $category): array
    {
        $ancestors = [];

        while ($category->parentId !== 0 && ($category = self::find($category->parentId)) !== null) {
            array_unshift($ancestors, $category);
        }

        return $ancestors;
    }

    /** @return list<Category> Semua kata harus cocok pada nama kategori atau induknya, misalnya "cpns verbal". */
    public static function search(string $query, int $limit = 30): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim($query)), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return [];
        }

        $matches = [];

        foreach (self::visible() as $category) {
            $name = mb_strtolower($category->name);
            $path = implode(' ', array_map(static fn (Category $c): string => $c->name, self::ancestorsOf($category)));
            $haystack = mb_strtolower("{$path} {$category->name} {$category->slug}");

            if (! array_all($words, static fn (string $word): bool => str_contains($haystack, $word))) {
                continue;
            }

            // Kecocokan pada nama sendiri tampil sebelum kecocokan yang hanya berasal dari induk.
            $inName = array_filter($words, static fn (string $word): bool => str_contains($name, $word));
            $matches[] = [count($words) - count($inName), $category];
        }

        usort($matches, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_slice(array_column($matches, 1), 0, $limit);
    }

    /** @return array<int, Category> */
    private static function visible(): array
    {
        if (self::$visible !== null) {
            return self::$visible;
        }

        $terms = get_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false]);
        $all = [];

        foreach (is_array($terms) ? $terms : [] as $term) {
            $all[$term->term_id] = Category::fromTerm($term);
        }

        $isVisible = static function (Category $category) use (&$isVisible, $all): bool {
            if ($category->status === CategoryStatus::Hidden) {
                return false;
            }

            return $category->parentId === 0
                || (isset($all[$category->parentId]) && $isVisible($all[$category->parentId]));
        };

        $visible = array_filter($all, $isVisible);
        uasort($visible, static fn (Category $a, Category $b): int
            => [$a->order, $a->name] <=> [$b->order, $b->name]);

        return self::$visible = $visible;
    }
}
