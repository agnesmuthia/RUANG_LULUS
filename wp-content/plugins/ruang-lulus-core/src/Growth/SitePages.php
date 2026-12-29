<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Seo;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Store\EbookType;
use WP_Post;

/** Mengumpulkan semua halaman publik: beranda, halaman, kategori yang sudah dibuka, materi, dan artikel. */
final class SitePages
{
    /** @return list<SitePage> */
    public static function all(): array
    {
        $front = (int) get_option('page_on_front');
        // Halaman hukum tidak perlu bersaing di hasil pencarian.
        $legal = [(int) get_option('wp_page_for_privacy_policy'), Pages::id('syarat-layanan')];
        $home = new SitePage('Beranda', home_url('/'), Keywords::homeTitle(), Keywords::homeDescription(), admin_url('options-general.php'), '');
        $posts = get_posts([
            'post_type' => ['page', 'post', Article::NAME, EbookType::NAME],
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => -1,
            'post__not_in' => array_filter([$front, ...$legal, ...array_map(Pages::id(...), Pages::PRIVATE_PAGES)]),
        ]);

        return [
            $home,
            ...array_map(self::fromPost(...), array_values(array_filter($posts, static fn (WP_Post $post): bool
                => ! Seo::isEmptyListing($post->ID) && ! ($post->post_type === Article::NAME && LessonAccess::inMemberField($post))))),
            ...array_map(self::fromCategory(...), self::openCategories(0)),
        ];
    }

    private static function fromPost(WP_Post $post): SitePage
    {
        $isGenerated = $post->post_type === 'page' && ($post->post_content === '' || str_contains($post->post_content, '[rl_'));

        return new SitePage(
            name: get_the_title($post),
            url: (string) get_permalink($post),
            title: Seo::postTitle($post),
            // Tanpa kutipan buatan penulis, deskripsinya hanya potongan awal isi, jadi dianggap belum ada.
            description: has_excerpt($post) ? Seo::postDescription($post) : '',
            editUrl: admin_url("post.php?post={$post->ID}&action=edit"),
            changed: $post->post_modified_gmt,
            words: $isGenerated ? null : self::countWords($post->post_content),
            postId: $post->ID,
        );
    }

    private static function fromCategory(Category $category): SitePage
    {
        $lessons = Lessons::under($category)['lessons'];

        return new SitePage(
            name: implode(', ', array_column([$category, ...array_reverse(array_slice(Catalog::ancestorsOf($category), 1))], 'name')),
            url: $category->url,
            title: Seo::categoryTitle($category),
            description: Seo::categoryDescription($category),
            editUrl: admin_url('term.php?taxonomy=' . CategoryTaxonomy::NAME . "&tag_ID={$category->id}"),
            changed: $lessons === [] ? '' : max(array_column($lessons, 'post_modified_gmt')),
        );
    }

    /** @return list<Category> */
    private static function openCategories(int $parentId): array
    {
        $open = [];

        foreach (Catalog::childrenOf($parentId) as $category) {
            if ($category->status === CategoryStatus::Open) {
                $open[] = $category;
            }

            array_push($open, ...self::openCategories($category->id));
        }

        return $open;
    }

    private static function countWords(string $content): int
    {
        return count(preg_split('/\s+/u', wp_strip_all_tags(strip_shortcodes($content)), flags: PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
