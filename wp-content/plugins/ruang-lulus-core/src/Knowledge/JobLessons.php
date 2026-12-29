<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;
use WP_Post;

/** Materi SKB disusun per jabatan. Jabatan Guru berisi pengantar, pedagogik untuk semua guru, dan satu bagian untuk setiap mata pelajaran. Jabatan lain, misalnya Polisi Kehutanan Pemula, boleh langsung berisi materi tanpa bagian. */
final class JobLessons
{
    private const string ROOT = 'asn/cpns/skb';
    private const string TEACHER = self::ROOT . '/guru';

    /** Kode materi yang sudah terlanjur berada langsung di SKB => kategori barunya. */
    private const array MOVES = [
        '000' => '',
        'PRK' => '/pedagogik/mengenal-murid',
        'INK' => '/pedagogik/mengenal-murid',
        'PRF' => '/pedagogik/mengenal-murid',
        'KAR' => '/pedagogik/mengenal-murid',
        'TEO' => '/pedagogik/teori-belajar',
        'GAG' => '/pedagogik/teori-belajar',
        'MEM' => '/pedagogik/teori-belajar',
        'MOT' => '/pedagogik/teori-belajar',
        'ILM' => '/pedagogik/merancang-pembelajaran',
        'BLM' => '/pedagogik/merancang-pembelajaran',
        'DES' => '/pedagogik/merancang-pembelajaran',
        'KRI' => '/pedagogik/merancang-pembelajaran',
        'ASE' => '/pedagogik/asesmen',
        'TIN' => '/pedagogik/asesmen',
        'KOM' => '/pedagogik/profesi-dan-lingkungan-sekolah',
        'KLS' => '/pedagogik/profesi-dan-lingkungan-sekolah',
        'ETI' => '/pedagogik/profesi-dan-lingkungan-sekolah',
        'AMN' => '/pedagogik/profesi-dan-lingkungan-sekolah',
    ];

    /** Memindahkan materi guru yang masih langsung di SKB. Status, isi, dan pilihan kategori buatan admin tidak diubah. */
    public static function organize(): void
    {
        $root = self::termId(self::ROOT);

        foreach ($root === 0 ? [] : self::MOVES as $code => $path) {
            $target = self::termId(self::TEACHER . $path);
            $posts = $target === 0 ? [] : get_posts([
                'post_type' => Article::NAME,
                'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
                'numberposts' => -1,
                'meta_key' => LessonImporter::META_CODE,
                'meta_value' => "MTR-SKB-GURU-{$code}",
            ]);

            foreach ($posts as $post) {
                if (wp_get_object_terms($post->ID, CategoryTaxonomy::NAME, ['fields' => 'ids']) === [$root]) {
                    wp_set_object_terms($post->ID, [$target], CategoryTaxonomy::NAME);
                }
            }
        }
    }

    public static function rootId(): int
    {
        $id = self::termId(self::ROOT);

        return Catalog::find($id) === null ? 0 : $id;
    }

    public static function includes(Category $category): bool
    {
        $root = self::termId(self::ROOT);

        return $root !== 0 && in_array($root, array_column([...Catalog::ancestorsOf($category), $category], 'id'), true);
    }

    /**
     * Isi halaman SKB, satu jabatan, atau satu bagiannya.
     *
     * @return array{category: Category, job: Category, total: int, choices: list<array{category: Category, count: int, packages: int}>, selectedId: int, lessons: list<WP_Post>, groups: list<array{title: string, lessons: list<WP_Post>}>, topics: list<Category>}|null Null bila di luar SKB atau SKB belum punya materi.
     */
    public static function page(Category $category): ?array
    {
        if (! self::includes($category)) {
            return null;
        }

        $path = [...Catalog::ancestorsOf($category), $category];
        $index = (int) array_search(self::termId(self::ROOT), array_column($path, 'id'), true);
        $root = $path[$index];
        $job = $path[$index + 1] ?? Catalog::childrenOf($root->id)[0] ?? null;
        if ($job === null || Lessons::under($root)['lessons'] === []) {
            return null;
        }

        $choice = $path[$index + 2] ?? null;
        ['lessons' => $lessons, 'topics' => $topics] = Lessons::under($choice === null ? $root : $category);
        $groups = [];

        if ($choice === null) {
            // Pengantar: hanya materi yang dicentang langsung pada SKB atau jabatannya.
            $lessons = array_values(array_filter($lessons, static fn (WP_Post $post): bool
                => array_intersect(self::termsOf($post), [$root->id, $job->id]) !== []));
            $topics = [];
            $groups[] = ['title' => '', 'lessons' => $lessons];
        } else {
            $byChild = [];

            foreach ($lessons as $lesson) {
                $byChild[self::childOf($lesson, $category)][] = $lesson;
            }

            $groups[] = ['title' => '', 'lessons' => $byChild[0] ?? []];

            foreach (Catalog::childrenOf($category->id) as $child) {
                $groups[] = ['title' => $child->name, 'lessons' => $byChild[$child->id] ?? []];
            }
        }

        $groups = array_values(array_filter($groups, static fn (array $group): bool => $group['lessons'] !== []));

        return [
            'category' => $category,
            'job' => $job,
            'total' => count(Lessons::under($job)['lessons']),
            'choices' => array_map(
                static fn (Category $item): array => ['category' => $item, 'count' => count(Lessons::under($item)['lessons']), 'packages' => count(JobExams::of($item))],
                Catalog::childrenOf($job->id),
            ),
            'selectedId' => $choice->id ?? $job->id,
            'lessons' => array_merge(...array_column($groups, 'lessons')),
            'groups' => $groups,
            'topics' => $topics,
        ];
    }

    /** "Materi SKB CPNS", "Materi SKB Guru", atau "Materi SKB Guru: Matematika". Kosong di luar SKB. */
    public static function heading(Category $category): string
    {
        if (! self::includes($category)) {
            return '';
        }

        $path = array_column([...Catalog::ancestorsOf($category), $category], 'name');
        $job = $path[3] ?? '';

        return match (true) {
            $job === '' => 'Materi SKB CPNS',
            count($path) === 4 => "Materi SKB {$job}",
            default => "Materi SKB {$job}: {$category->name}",
        };
    }

    public static function isTeacher(Category $category): bool
    {
        $teacher = self::termId(self::TEACHER);

        return $teacher !== 0 && in_array($teacher, array_column([...Catalog::ancestorsOf($category), $category], 'id'), true);
    }

    /** @return list<Category> Jabatan selain guru yang materinya sudah terbit. */
    public static function otherJobs(): array
    {
        return array_values(array_filter(
            Catalog::childrenOf(self::termId(self::ROOT)),
            static fn (Category $job): bool => ! self::isTeacher($job) && Lessons::under($job)['lessons'] !== [],
        ));
    }

    /**
     * Nama jabatan untuk kartu paket. Lebih dari tiga jabatan diringkas supaya kartunya tidak terlalu panjang.
     *
     * @param list<string> $names
     */
    public static function jobSummary(array $names): string
    {
        return count($names) > 3 ? "{$names[0]} dan " . (count($names) - 1) . ' jabatan lain' : ExamRepository::join($names);
    }

    /** Isi SKB guru yang sudah terbit, untuk kartu paket. Contoh: "pedagogik dan 3 mata pelajaran". */
    public static function teacherSummary(): string
    {
        $teacher = Catalog::find(self::termId(self::TEACHER));
        $page = $teacher === null ? null : self::page($teacher);
        $subjects = count(array_filter($page['choices'] ?? [], static fn (array $choice): bool
            => $choice['count'] > 0 && $choice['category']->id !== self::termId(self::TEACHER . '/pedagogik')));

        return $subjects === 0 ? 'pedagogik' : "pedagogik dan {$subjects} mata pelajaran";
    }

    private static function termId(string $key): int
    {
        return (int) (((array) get_option('rl_seeded_categories', []))[$key] ?? 0);
    }

    /** @return list<int> */
    private static function termsOf(WP_Post $post): array
    {
        return array_column(get_the_terms($post, CategoryTaxonomy::NAME) ?: [], 'term_id');
    }

    /** @return int Anak langsung dari $parent yang memuat materi ini, atau 0 bila materinya langsung di $parent. */
    private static function childOf(WP_Post $post, Category $parent): int
    {
        foreach (self::termsOf($post) as $termId) {
            foreach ([$termId, ...get_ancestors($termId, CategoryTaxonomy::NAME, 'taxonomy')] as $id) {
                if (Catalog::find($id)?->parentId === $parent->id) {
                    return $id;
                }
            }
        }

        return 0;
    }
}
