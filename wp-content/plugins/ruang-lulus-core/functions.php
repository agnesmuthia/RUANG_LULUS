<?php

/** Fungsi pendek untuk dipakai tema. Tema sebaiknya hanya memakai fungsi di file ini. */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Shortcodes;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Sources\SourceRepository;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

/** Alamat halaman plugin, misalnya rl_url('daftar'). */
function rl_url(string $page): string
{
    return Pages::url($page);
}

/** @return list<Category> */
function rl_rooms(): array
{
    return Catalog::rooms();
}

/** @return list<Category> */
function rl_category_children(int $parentId): array
{
    return Catalog::childrenOf($parentId);
}

/** @return list<Category> */
function rl_category_ancestors(Category $category): array
{
    return Catalog::ancestorsOf($category);
}

/** @return list<Category> */
function rl_search_categories(string $query): array
{
    return Catalog::search($query);
}

/** Kategori pada halaman yang sedang dibuka. */
function rl_current_category(): ?Category
{
    return CategorySeo::current();
}

/** Kategori dari daftar awal berdasarkan kuncinya, misalnya rl_category('asn/cpns'). */
function rl_category(string $key): ?Category
{
    $id = (int) (get_option('rl_seeded_categories', [])[$key] ?? 0);

    return $id > 0 ? Catalog::find($id) : null;
}

/** @return list<object> */
function rl_category_sources(Category $category): array
{
    return SourceRepository::publicFor($category);
}

/** Simulasi dan latihan pada satu kategori, atau teks kosong bila belum ada yang terbit. */
function rl_practice_html(Category $category): string
{
    return Shortcodes::exams($category->id);
}

/** Alamat halaman depan Pojok Ilmu. */
function rl_knowledge_url(): string
{
    return Article::url();
}

/** Benar pada halaman depan Pojok Ilmu, rubriknya, dan setiap tulisannya. */
function rl_is_knowledge(): bool
{
    return Article::isListing() || is_singular(Article::NAME);
}

/** @return list<WP_Term> Rubrik yang sudah punya tulisan terbit. */
function rl_rubrics(): array
{
    $terms = get_terms(['taxonomy' => Article::RUBRIC, 'orderby' => 'term_id']);

    return is_array($terms) ? $terms : [];
}

/** Rubrik pertama sebuah tulisan. */
function rl_rubric_of(?WP_Post $post = null): ?WP_Term
{
    $terms = get_the_terms($post ?? get_post(), Article::RUBRIC);

    return is_array($terms) ? $terms[0] : null;
}

function rl_setting(string $key): mixed
{
    return Settings::get($key);
}

function rl_is_page(string $page): bool
{
    return Pages::is($page);
}

/** Halaman akun: daftar, masuk, verifikasi, dasbor, profil, ujian, dan hasil. */
function rl_is_private_page(): bool
{
    return Pages::isPrivate();
}
