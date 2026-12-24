<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Support\Settings;

/**
 * Judul, deskripsi, gambar saat dibagikan, dan data terstruktur.
 * Semuanya berhenti bila Rank Math terpasang, supaya tidak tercetak dua kali.
 */
final class Seo
{
    private const string HOME_TITLE = 'Latihan Soal dan Simulasi CPNS, TKA, UTBK, LPDP';
    private const string HOME_DESCRIPTION = 'Latihan soal, simulasi, dan materi persiapan ujian CPNS, TKA, UTBK, LPDP, POLRI/TNI, dan lainnya dalam satu akun.';

    private const string KNOWLEDGE_DESCRIPTION = 'Tulisan singkat tentang sejarah, fakta unik, dan materi pelajaran untuk menambah pengetahuan umum dan persiapan ujian.';

    /** Judul hasil pencarian untuk halaman yang judul tampilannya terlalu umum. */
    private const array PAGE_TITLES = [
        'simulasi' => 'Simulasi CAT CPNS dan Latihan Soal Gratis',
        'ruang' => 'Daftar Ujian: CPNS, TKA, UTBK, LPDP, dan Lainnya',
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
        // Halaman simulasi yang masih kosong belum pantas muncul di Google.
        add_filter('wp_robots', static fn (array $robots): array
            => Pages::is('simulasi') && ExamRepository::open() === [] && PracticeCatalog::groups() === []
                ? ['noindex' => true, 'follow' => true]
                : $robots);
    }

    /** Judul bawaan kategori. Kata "Latihan Soal" hanya dipakai bila isinya memang sudah dibuka. */
    public static function categoryTitle(Category $category): string
    {
        $custom = (string) get_term_meta($category->id, CategoryTaxonomy::META_SEO_TITLE, true);
        $ancestors = Catalog::ancestorsOf($category);
        $isOpen = $category->status === CategoryStatus::Open;

        return match (true) {
            $custom !== '' => $custom,
            $ancestors === [] => $category->name . ': ' . implode(', ', array_slice(array_column(Catalog::childrenOf($category->id), 'name'), 0, 4)),
            count($ancestors) === 1 => $isOpen ? "Latihan Soal {$category->name} dan Simulasi" : "Persiapan {$category->name}",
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
        $page = array_find(array_keys(self::PAGE_TITLES), Pages::is(...));

        if (is_front_page()) {
            return ['title' => get_bloginfo('name'), 'tagline' => self::HOME_TITLE];
        }

        $parts['title'] = match (true) {
            $category !== null => self::categoryTitle($category),
            is_post_type_archive(Article::NAME) => 'Pojok Ilmu: Sejarah, Fakta Unik, dan Materi Pelajaran',
            is_tax(Article::RUBRIC) => single_term_title('', false) . ' - Pojok Ilmu',
            $page !== null => self::PAGE_TITLES[$page],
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
            $category !== null => $category->url,
            is_post_type_archive(Article::NAME) => Article::url(),
            is_tax(Article::RUBRIC) => (string) get_term_link(get_queried_object()),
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
        $text = match (true) {
            is_front_page() => self::HOME_DESCRIPTION,
            $category !== null => (string) get_term_meta($category->id, CategoryTaxonomy::META_SEO_DESCRIPTION, true) ?: $category->description,
            is_post_type_archive(Article::NAME) => self::KNOWLEDGE_DESCRIPTION,
            is_tax(Article::RUBRIC) => term_description(),
            is_singular() => has_excerpt() || is_single() ? get_the_excerpt() : '',
            default => '',
        };

        return wp_html_excerpt(trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($text))), 160, '…');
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

        if (is_front_page()) {
            return [$organization, ['@type' => 'WebSite', 'name' => get_bloginfo('name'), 'url' => home_url('/'), 'inLanguage' => 'id-ID']];
        }

        if ($category !== null) {
            return [self::breadcrumbs([...Catalog::ancestorsOf($category), $category])];
        }

        if (! is_single()) {
            return [];
        }

        return [array_filter([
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
     * @return array<string, mixed>
     */
    private static function breadcrumbs(array $path): array
    {
        $crumbs = [[get_bloginfo('name'), home_url('/')], ...array_map(static fn (Category $step): array => [$step->name, $step->url], $path)];

        return ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            static fn (array $crumb, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb[0], 'item' => $crumb[1]],
            $crumbs,
            array_keys($crumbs),
        )];
    }
}
