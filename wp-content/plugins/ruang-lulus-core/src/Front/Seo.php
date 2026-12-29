<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Growth\Keywords;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\Offer;
use RuangLulus\Core\Support\Settings;
use WP_Post;

/**
 * Judul, deskripsi, gambar saat dibagikan, dan data terstruktur.
 * Semuanya berhenti bila Rank Math terpasang, supaya tidak tercetak dua kali.
 */
final class Seo
{
    /** Judul hasil pencarian untuk halaman yang judul tampilannya terlalu umum. */
    private const array PAGE_TITLES = [
        'simulasi' => 'Simulasi CAT CPNS dan Latihan Soal Gratis',
        'ruang' => 'Daftar Ujian: CPNS, TKA, UTBK, LPDP, dan Lainnya',
        'materi' => 'Materi Belajar CPNS, PPPK, OSN, dan Ujian Lain',
        'tentang' => 'Tentang Kami',
    ];

    public static function register(): void
    {
        add_filter('document_title_parts', self::title(...));
        // Isi situs berbahasa Indonesia walau bahasa wp-admin berbeda.
        add_filter('language_attributes', static fn (string $attributes): string
            => is_admin() ? $attributes : (string) preg_replace('/lang="[^"]*"/', 'lang="id-ID"', $attributes));
        add_filter('document_title_separator', static fn (): string => '|');
        add_action('wp_head', self::head(...), 5);
        // Halaman simulasi dan materi yang masih kosong belum pantas muncul di Google.
        add_filter('wp_robots', static fn (array $robots): array
            => is_page() && self::isEmptyListing(get_queried_object_id()) ? ['noindex' => true, 'follow' => true] : $robots);
        add_filter('wp_robots', static fn (array $robots): array
            => is_post_type_archive(EbookType::NAME) && EbookRepository::published(1) === [] ? ['noindex' => true, 'follow' => true] : $robots);
        // Materi khusus member hanya berisi ringkasan bagi Google. Yang disimpan cukup halaman bidangnya.
        add_filter('wp_robots', static fn (array $robots): array
            => is_singular(Article::NAME) && LessonAccess::inMemberField(get_queried_object()) ? ['noindex' => true, 'follow' => true] : $robots);
        add_filter('wp_sitemaps_posts_query_args', static function (array $args, string $type): array {
            $ids = $type === Article::NAME ? LessonAccess::memberFieldIds() : [];

            return $ids === [] ? $args : ['tax_query' => [['taxonomy' => CategoryTaxonomy::NAME, 'terms' => $ids, 'operator' => 'NOT IN']]] + $args;
        }, 10, 2);
        add_filter('get_canonical_url', self::canonical(...), 10, 2);
    }

    /** Halaman simulasi atau materi yang belum punya isi. */
    public static function isEmptyListing(int $pageId): bool
    {
        return match ($pageId) {
            0 => false,
            Pages::id('simulasi') => ExamRepository::open() === [] && PracticeCatalog::groups() === [],
            Pages::id('materi') => ! Lessons::exist(),
            default => ($field = CivilGuide::sampleField(CivilGuide::pageOf($pageId) ?? '')) !== null && CivilGuide::samples($field) === [],
        };
    }

    /** /materi/?ujian=cpns&bidang=twk berisi materi yang sama dengan /ruang/asn/cpns/twk/, jadi Google cukup menyimpan yang kedua. Begitu juga pengantar ujiannya. */
    private static function canonical(string $url, WP_Post $post): string
    {
        $slug = static fn (string $key): string => sanitize_title(wp_unslash($_GET[$key] ?? ''));

        if ($post->ID !== Pages::id('materi') || $slug('ujian') === '') {
            return $url;
        }

        $exam = array_find(Catalog::exams(), static fn (Category $category): bool => $category->slug === $slug('ujian'));
        $target = $slug('bidang') === '' ? $exam : array_find($exam === null ? [] : Catalog::childrenOf($exam->id), static fn (Category $category): bool => $category->slug === $slug('bidang'));

        return $target?->status === CategoryStatus::Open && Lessons::section($target) !== null ? $target->url : $url;
    }

    /** Judul hasil pencarian untuk halaman, artikel, dan materi. Materi ditambah nama ujiannya selama masih muat. */
    public static function postTitle(WP_Post $post): string
    {
        $page = array_find(array_keys(self::PAGE_TITLES), static fn (string $slug): bool => Pages::id($slug) === $post->ID);
        $title = $page === null ? wp_specialchars_decode(get_the_title($post), ENT_QUOTES) : self::PAGE_TITLES[$page];

        if ($post->post_type !== Article::NAME) {
            return $title;
        }

        $names = array_unique(array_column(array_reverse(array_slice(self::lessonPath($post), 1, 2)), 'name'));
        $missing = array_filter($names, static fn (string $name): bool => mb_stripos($title, $name) === false);

        if ($missing === []) {
            return $title;
        }

        $suffix = implode(' ', $missing);

        return array_find(
            ["{$title} - Materi {$suffix}", "{$title} - {$suffix}"],
            static fn (string $full): bool => mb_strlen($full) <= SiteAudit::TITLE_LENGTH,
        ) ?? $title;
    }

    public static function postDescription(WP_Post $post): string
    {
        return self::shorten(has_excerpt($post) || $post->post_type !== 'page' ? get_the_excerpt($post) : '');
    }

    public static function categoryDescription(Category $category): string
    {
        return self::shorten((string) get_term_meta($category->id, CategoryTaxonomy::META_SEO_DESCRIPTION, true) ?: CivilGuide::searchDescription($category) ?: Keywords::forCategory($category, isTitle: false) ?: $category->description);
    }

    /** @return list<Category> Dari ruang sampai kategori materi ini. */
    private static function lessonPath(WP_Post $post): array
    {
        foreach (get_the_terms($post, CategoryTaxonomy::NAME) ?: [] as $term) {
            $category = Catalog::find($term->term_id);

            if ($category !== null) {
                return [...Catalog::ancestorsOf($category), $category];
            }
        }

        return [];
    }

    private static function shorten(string $text): string
    {
        return wp_html_excerpt(trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($text))), 160, '…');
    }

    /** Judul bawaan kategori. Kata "Latihan Soal" hanya dipakai bila isinya memang sudah dibuka. */
    public static function categoryTitle(Category $category): string
    {
        $custom = (string) get_term_meta($category->id, CategoryTaxonomy::META_SEO_TITLE, true);
        $ancestors = Catalog::ancestorsOf($category);
        $isOpen = $category->status === CategoryStatus::Open;

        return match (true) {
            $custom !== '' => $custom,
            ($job = JobLessons::heading($category)) !== '' => str_replace(':', '', $job) . (str_contains($job, 'CPNS') ? '' : ' CPNS'),
            $isOpen && ($guide = CivilGuide::searchTitle($category)) !== '' => $guide,
            $isOpen && ($keyword = Keywords::forCategory($category, isTitle: true)) !== '' => $keyword,
            $ancestors === [] => $category->name . ': ' . implode(', ', array_slice(array_column(Catalog::childrenOf($category->id), 'name'), 0, 4)),
            count($ancestors) === 1 => $isOpen ? "Latihan Soal {$category->name} dan Simulasi" : "Persiapan {$category->name}",
            $isOpen && Lessons::exist($category) => "Materi dan Latihan Soal {$category->name} {$ancestors[1]->name}",
            default => ($isOpen ? 'Latihan Soal ' : '') . "{$category->name} {$ancestors[1]->name}" . ($isOpen ? ' dan Pembahasan' : ''),
        };
    }

    /**
     * @param array<string, string> $parts
     * @return array<string, string>
     */
    private static function title(array $parts): array
    {
        $category = CategorySeo::current();

        if (is_front_page()) {
            // Yang diketik orang ditaruh di depan, nama situs di belakang.
            return ['title' => Keywords::homeTitle(), 'site' => get_bloginfo('name')];
        }

        $parts['title'] = match (true) {
            $category !== null => self::categoryTitle($category),
            is_post_type_archive(EbookType::NAME) => 'E-book Persiapan Ujian CPNS, TKA, UTBK, dan LPDP',
            is_singular() => self::postTitle(get_queried_object()),
            is_404() => 'Halaman tidak ditemukan',
            default => $parts['title'] ?? '',
        };

        return $parts;
    }

    private static function head(): void
    {
        $verification = Settings::get('google_verification');

        if ($verification !== '' && is_front_page()) {
            printf('<meta name="google-site-verification" content="%s">' . "\n", esc_attr($verification));
        }

        if (defined('RANK_MATH_VERSION') || Pages::isPrivate() || is_404() || is_search()) {
            return;
        }

        $category = CategorySeo::current();
        $url = match (true) {
            is_front_page() => home_url('/'),
            is_post_type_archive(EbookType::NAME) => EbookType::url(),
            $category !== null => $category->url,
            is_singular() => (string) wp_get_canonical_url(),
            default => '',
        };
        $description = self::description($category);

        if ($description !== '') {
            printf('<meta name="description" content="%s">' . "\n", esc_attr($description));
        }

        // Untuk halaman dan artikel, WordPress sudah mencetak tautan kanonisnya.
        if ($url !== '' && ! is_singular() && ! is_paged()) {
            printf('<link rel="canonical" href="%s">' . "\n", esc_url($url));
        }

        if ($url !== '') {
            self::shareTags($url, $description);
        }

        foreach (self::schemas($category, $url, $description) as $schema) {
            wp_print_inline_script_tag(
                (string) wp_json_encode(['@context' => 'https://schema.org'] + $schema, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ['type' => 'application/ld+json'],
            );
        }
    }

    private static function description(?Category $category): string
    {
        return match (true) {
            is_front_page() => Keywords::homeDescription(),
            is_post_type_archive(EbookType::NAME) => 'E-book persiapan ujian CPNS, PPPK, TKA, UTBK, LPDP, dan lainnya: ringkasan materi dan latihan yang bisa dibaca kapan saja.',
            $category !== null => self::categoryDescription($category),
            is_singular() => self::postDescription(get_queried_object()),
            default => '',
        };
    }

    /** Dipakai WhatsApp, Instagram, Facebook, dan X saat tautan dibagikan. */
    private static function shareTags(string $url, string $description): void
    {
        $default = get_theme_file_path('assets/img/bagikan.png');
        $image = (is_singular() ? get_the_post_thumbnail_url(null, 'large') : false)
            ?: (is_file($default) ? get_theme_file_uri('assets/img/bagikan.png') : '');
        $tags = array_filter([
            'og:type' => is_single() ? 'article' : 'website',
            'og:locale' => 'id_ID',
            'og:site_name' => get_bloginfo('name'),
            'og:title' => wp_get_document_title(),
            'og:description' => $description,
            'og:url' => $url,
            'og:image' => $image,
        ]);

        foreach ($tags as $property => $content) {
            printf('<meta property="%s" content="%s">' . "\n", esc_attr($property), esc_attr($content));
        }

        echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    }

    /** @return list<array<string, mixed>> */
    private static function schemas(?Category $category, string $url, string $description): array
    {
        $organization = array_filter([
            '@type' => 'Organization',
            '@id' => home_url('/#organisasi'),
            'name' => get_bloginfo('name'),
            'url' => home_url('/'),
            'logo' => get_theme_file_uri('assets/logo/favicon-180.png'),
            'sameAs' => Settings::get('instagram') !== '' ? ['https://www.instagram.com/' . Settings::get('instagram') . '/'] : [],
        ]);

        $ebook = is_singular(EbookType::NAME) ? EbookRepository::find(get_queried_object_id()) : null;

        if ($ebook !== null) {
            return [array_filter([
                '@type' => 'Product',
                'name' => $ebook->title,
                'description' => $description,
                'image' => get_the_post_thumbnail_url($ebook->id, 'large') ?: null,
                'brand' => ['@type' => 'Brand', 'name' => get_bloginfo('name')],
                'offers' => [
                    '@type' => 'Offer',
                    'price' => $ebook->due(),
                    'priceCurrency' => 'IDR',
                    'url' => $url,
                    'availability' => 'https://schema.org/' . (Offer::for($ebook, 0)->url === '' ? 'PreOrder' : 'InStock'),
                ],
            ])];
        }

        if (is_front_page()) {
            return [$organization, ['@type' => 'WebSite', 'name' => get_bloginfo('name'), 'url' => home_url('/'), 'inLanguage' => 'id-ID']];
        }

        if ($category !== null) {
            return [self::breadcrumbs([...Catalog::ancestorsOf($category), $category])];
        }

        $exam = is_page() && CivilGuide::pageOf(get_queried_object_id()) !== null ? CivilGuide::exam() : null;

        if ($exam !== null) {
            return [self::breadcrumbs([...Catalog::ancestorsOf($exam), $exam], [get_the_title(), $url])];
        }

        if (! is_single()) {
            return [];
        }

        $path = self::lessonPath(get_queried_object());

        return [...($path === [] ? [] : [self::breadcrumbs($path, [get_the_title(), $url])]), array_filter([
            '@type' => 'Article',
            'headline' => get_the_title(),
            'description' => $description,
            'mainEntityOfPage' => $url,
            'datePublished' => get_the_date('c'),
            'dateModified' => get_the_modified_date('c'),
            'image' => get_the_post_thumbnail_url(null, 'large') ?: null,
            'author' => ['@id' => $organization['@id']] + $organization,
            'publisher' => $organization,
            'inLanguage' => 'id-ID',
        ])];
    }

    /**
     * @param list<Category> $path
     * @param array{string, string}|null $last Judul dan alamat halaman di bawah kategori terakhir.
     * @return array<string, mixed>
     */
    private static function breadcrumbs(array $path, ?array $last = null): array
    {
        $crumbs = [[get_bloginfo('name'), home_url('/')], ...array_map(static fn (Category $step): array => [$step->name, $step->url], $path), ...array_filter([$last])];

        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            static fn (array $crumb, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb[0], 'item' => $crumb[1]],
            $crumbs,
            array_keys($crumbs),
        )];
    }
}
