<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Catalog\Olympiad;
use WP_Post;

/** Daftar materi pelajaran satu ujian, disusun per bidang menurut urutan belajarnya. */
final class Lessons
{
    /** Selalu tampil sebagai pilihan. Ujian lain ikut tampil begitu punya materi terbit. */
    private const array ALWAYS = [
        'asn/cpns', 'asn/pppk', 'osn/osn-sd', 'osn/osn-smp', 'osn/osn-sma',
        'polri-tni/akpol', 'polri-tni/bintara-polri', 'polri-tni/tamtama-polri', 'polri-tni/akademi-militer', 'polri-tni/bintara-tni', 'polri-tni/tamtama-tni',
        'sekolah/tka-sd', 'sekolah/tka-smp', 'sekolah/tka-sma', 'sekolah/tka-smk',
        'scholarship/lpdp', 'bahasa/ielts-academic',
    ];

    /** @return list<Category> */
    public static function exams(): array
    {
        $ids = array_merge(...array_map(
            static fn (WP_Post $post): array => array_column(get_the_terms($post, CategoryTaxonomy::NAME) ?: [], 'term_id'),
            self::query([]),
        ));
        $withLessons = array_flip(array_filter(array_map(static fn (int $id): int => self::examOf($id)->id ?? 0, $ids)));
        $seeded = (array) get_option('rl_seeded_categories', []);
        $always = array_filter(array_map(static fn (string $key): ?Category => Catalog::find((int) ($seeded[$key] ?? 0)), self::ALWAYS));
        $others = array_filter(Catalog::exams(), static fn (Category $exam): bool
            => isset($withLessons[$exam->id]) && ! in_array($exam->id, array_column($always, 'id'), true));

        return [...array_values($always), ...array_values($others)];
    }

    public static function exist(?Category $exam = null): bool
    {
        return self::query($exam === null ? [] : [['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $exam->id]]) !== [];
    }

    /**
     * Susunan materi satu ujian: materi umum, lalu tiap bidang dengan submaterinya. Contohnya CPNS berisi TWK, dan TWK berisi Pancasila.
     *
     * @return list<array{category: Category, lessons: list<WP_Post>, topics: list<Category>}> `topics` adalah submateri yang belum punya materi terbit.
     */
    public static function outline(Category $exam): array
    {
        $lessons = [];

        foreach (self::query([['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $exam->id]]) as $post) {
            $lessons[self::fieldOf($post, $exam)->id][] = $post;
        }

        $groups = isset($lessons[$exam->id]) ? [['category' => $exam, 'lessons' => $lessons[$exam->id], 'topics' => []]] : [];

        foreach (Catalog::childrenOf($exam->id) as $field) {
            // Tahap seleksi OSN bukan bidang belajar.
            if (! Olympiad::isStage($field)) {
                $written = $lessons[$field->id] ?? [];
                $groups[] = ['category' => $field, 'lessons' => $written, 'topics' => self::unwritten($field, $written)];
            }
        }

        return $groups;
    }

    /**
     * Bagian materi yang tampil di halaman sebuah ujian atau bidang, beserta pilihan bidang lainnya.
     * Halaman ujian memuat pengantarnya, atau bidang pertama bila belum ada pengantar.
     *
     * Untuk SKB, `active` adalah bidang SKB dan isinya disusun oleh JobLessons.
     *
     * @return array{exam: Category, fields: list<Category>, active: array{category: Category, lessons: list<WP_Post>, topics: list<Category>}}|null
     */
    public static function section(Category $category): ?array
    {
        $exam = self::examOf($category->id);

        if ($exam === null) {
            return null;
        }

        $groups = array_values(array_filter(self::outline($exam), static fn (array $group): bool => $group['lessons'] !== []));
        $path = array_column([...Catalog::ancestorsOf($category), $category], 'id');
        $active = array_find($groups, static fn (array $group): bool => $group['category']->id === $category->id
            || (JobLessons::includes($group['category']) && in_array($group['category']->id, $path, true)));

        if ($active === null && $category->id === $exam->id && ! Olympiad::includes($exam)) {
            $active = $groups[0] ?? null;
        }

        // Submateri seperti Pancasila berada di bawah bidang, jadi tidak ada di daftar pilihan.
        if ($active === null && $category->id !== $exam->id) {
            $active = ['category' => $category, ...self::under($category)];
        }

        return ($active['lessons'] ?? []) === [] ? null : ['exam' => $exam, 'fields' => array_column($groups, 'category'), 'active' => $active];
    }

    /** @return array{lessons: list<WP_Post>, topics: list<Category>} Semua materi di bawah satu bidang atau submateri. */
    public static function under(Category $category): array
    {
        $lessons = self::query([['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $category->id]]);

        return ['lessons' => $lessons, 'topics' => self::unwritten($category, $lessons)];
    }

    /**
     * @param list<WP_Post> $lessons
     * @return list<Category> Submateri yang belum punya materi terbit.
     */
    private static function unwritten(Category $field, array $lessons): array
    {
        $covered = array_map(static fn (WP_Post $post): int => self::fieldOf($post, $field)->id, $lessons);

        return array_values(array_filter(Catalog::childrenOf($field->id), static fn (Category $topic): bool => ! in_array($topic->id, $covered, true)));
    }

    /** Ujian dari sebuah kategori, misalnya CPNS untuk Pancasila. */
    public static function examOf(int $termId): ?Category
    {
        $category = Catalog::find($termId);

        return $category === null ? null : [...Catalog::ancestorsOf($category), $category][1] ?? null;
    }

    /**
     * @param list<array<string, mixed>> $terms
     * @return list<WP_Post>
     */
    private static function query(array $terms): array
    {
        return get_posts([
            'post_type' => Article::NAME,
            'numberposts' => -1,
            'orderby' => ['menu_order' => 'ASC', 'date' => 'ASC'],
            'tax_query' => $terms,
        ]);
    }

    /** Anak langsung dari kategori ini yang memuat kategori tulisannya, atau kategori itu sendiri. */
    private static function fieldOf(WP_Post $post, Category $exam): Category
    {
        foreach (get_the_terms($post, CategoryTaxonomy::NAME) ?: [] as $term) {
            $category = Catalog::find($term->term_id);

            while ($category !== null && $category->parentId !== $exam->id) {
                $category = Catalog::find($category->parentId);
            }

            if ($category !== null) {
                return $category;
            }
        }

        return $exam;
    }
}
