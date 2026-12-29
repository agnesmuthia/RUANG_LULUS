<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Seo;
use RuangLulus\Core\Knowledge\Article;

/**
 * Menghubungkan kata kunci di data/kata-kunci.php dengan isi situs yang benar-benar terbit.
 * Ujian yang soalnya belum terbit tidak pernah disebut di beranda.
 *
 * @phpstan-type Link array{phrase: string, url: string, isReady: bool}
 * @phpstan-type Group array{name: string, title: string, text: string, packets: int, isFree: bool, links: list<Link>}
 */
final class Keywords
{
    private const string PAGE = 'halaman:';

    /** @var list<Group>|null */
    private static ?array $groups = null;

    /** @var array{exams: list<object>, tested: array<int, true>, written: array<int, true>}|null */
    private static ?array $content = null;

    public static function forget(): void
    {
        self::$groups = self::$content = null;
    }

    /** @return list<Group> Semua kelompok, termasuk yang belum terbit. Dipakai di wp-admin. */
    public static function all(): array
    {
        return self::$groups ??= array_map(self::group(...), self::data()['groups']);
    }

    /** @return list<Group> Hanya ujian yang paket soalnya sudah terbit, dengan tautan yang sudah berisi. */
    public static function ready(): array
    {
        return array_map(
            static fn (array $group): array => ['links' => array_values(array_filter($group['links'], static fn (array $link): bool => $link['isReady']))] + $group,
            array_values(array_filter(self::all(), static fn (array $group): bool => $group['packets'] > 0)),
        );
    }

    /** Judul beranda. Nama ujian ditambahkan selama judulnya, termasuk nama situs, belum terpotong di hasil pencarian. */
    public static function homeTitle(): string
    {
        $build = static fn (array $names): string => 'Latihan Soal ' . implode(', ', $names) . ' Gratis';
        $limit = SiteAudit::TITLE_LENGTH - mb_strlen(' | ' . get_bloginfo('name'));
        $names = array_reduce(
            array_column(self::ready(), 'name'),
            static fn (array $names, string $name): array => mb_strlen($build([...$names, $name])) <= $limit ? [...$names, $name] : $names,
            [],
        );

        return $names === [] ? 'Latihan Soal dan Simulasi Ujian Online' : $build($names);
    }

    public static function homeDescription(): string
    {
        $names = array_column(self::ready(), 'name');

        return $names === []
            ? 'Latihan soal, simulasi ujian online, dan materi persiapan CPNS, sekolah, kampus, dan beasiswa dalam satu akun.'
            : 'Simulasi ujian online dan latihan soal ' . implode(', ', $names) . ', lengkap dengan pembahasan. Coba gratis tanpa daftar.';
    }

    /** Judul atau deskripsi hasil pencarian sebuah kategori, atau teks kosong bila soalnya belum terbit. */
    public static function forCategory(Category $category, bool $isTitle): string
    {
        $path = array_search($category->id, (array) get_option('rl_seeded_categories', []), false);

        return $path !== false && isset(self::content()['tested'][$category->id]) ? self::data()['pages'][$path][$isTitle ? 0 : 1] ?? '' : '';
    }

    /**
     * @param array{name: string, title: string, text: string, exams: list<string>, links: array<string, string>} $group
     * @return Group
     */
    private static function group(array $group): array
    {
        $ids = array_map(static fn (string $path): int => self::category($path)->id ?? 0, $group['exams']);
        $exams = array_filter(self::content()['exams'], static fn (object $exam): bool
            => $exam->packet !== '' && in_array(Catalog::examOf((int) $exam->term_id)?->id, $ids, true));

        return [
            'name' => $group['name'],
            'title' => $group['title'],
            'text' => $group['text'],
            'packets' => count($exams),
            'isFree' => array_any($exams, static fn (object $exam): bool => (int) $exam->min_tier < Tier::Premium->value || (int) $exam->free_questions > 0),
            'links' => array_map(self::link(...), array_keys($group['links']), array_values($group['links'])),
        ];
    }

    /** @return Link */
    private static function link(string $phrase, string $target): array
    {
        if (str_starts_with($target, self::PAGE)) {
            $page = substr($target, strlen(self::PAGE));
            $id = Pages::id($page);

            return ['phrase' => $phrase, 'url' => Pages::url($page), 'isReady' => $id > 0 && get_post_status($id) === 'publish' && ! Seo::isEmptyListing($id)];
        }

        $category = self::category($target);
        ['tested' => $tested, 'written' => $written] = self::content();

        return [
            'phrase' => $phrase,
            'url' => $category->url ?? '',
            'isReady' => $category?->status === CategoryStatus::Open
                // Kata "materi" dan "persiapan" dijawab oleh materi, sisanya boleh oleh soal atau materi.
                && (isset($written[$category->id]) || (isset($tested[$category->id]) && preg_match('/^(materi|persiapan|tahapan)/i', $phrase) !== 1)),
        ];
    }

    private static function category(string $path): ?Category
    {
        return Catalog::find((int) (get_option('rl_seeded_categories', [])[$path] ?? 0));
    }

    /**
     * Kategori yang punya soal terbit dan yang punya materi terbit, beserta semua induknya.
     *
     * @return array{exams: list<object>, tested: array<int, true>, written: array<int, true>}
     */
    private static function content(): array
    {
        if (self::$content !== null) {
            return self::$content;
        }

        $withParents = static function (array $ids): array {
            $all = [];

            foreach (array_unique(array_map(intval(...), $ids)) as $id) {
                $category = Catalog::find($id);

                foreach ($category === null ? [] : [$category, ...Catalog::ancestorsOf($category)] as $step) {
                    $all[$step->id] = true;
                }
            }

            return $all;
        };
        $exams = ExamRepository::open();
        $lessons = get_posts(['post_type' => Article::NAME, 'numberposts' => -1, 'fields' => 'ids']);
        $terms = $lessons === [] ? [] : wp_get_object_terms($lessons, CategoryTaxonomy::NAME, ['fields' => 'ids']);

        return self::$content = [
            'exams' => $exams,
            'tested' => $withParents(array_merge(array_column($exams, 'term_id'), ...array_map(static fn (object $exam): array => array_column($exam->sections, 'term_id'), $exams))),
            'written' => $withParents(is_array($terms) ? $terms : []),
        ];
    }

    /** @return array{groups: list<array{name: string, title: string, text: string, exams: list<string>, links: array<string, string>}>, pages: array<string, array{string, string}>} */
    private static function data(): array
    {
        static $data;

        return $data ??= require RL_CORE_DIR . '/data/kata-kunci.php';
    }
}
