<?php

/** Fungsi pendek untuk dipakai tema. Tema sebaiknya hanya memakai fungsi di file ini. */

declare(strict_types=1);

use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Catalog\Olympiad;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Shortcodes;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Questions\QuestionRepository;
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

/** Perbandingan akun gratis dan member. */
function rl_plans_html(): string
{
    return View::render('pilihan-paket');
}

/** Satu iklan di bawah isi materi, atau teks kosong bila pengunjung ini tidak boleh melihat iklan. */
function rl_ad_html(?Category $category): string
{
    return AdSlot::html($category);
}

/** Alamat halaman Materi. */
function rl_knowledge_url(): string
{
    return Article::url();
}

/** Benar pada halaman Materi dan setiap materinya. */
function rl_is_knowledge(): bool
{
    return Pages::is('materi') || is_singular(Article::NAME);
}

/** @return list<Category> Jenjang OSN: SD, SMP, dan SMA. */
function rl_olympiad_levels(): array
{
    return Olympiad::levels();
}

function rl_is_olympiad(Category $category): bool
{
    return Olympiad::includes($category);
}

/** Tahap seleksi seperti OSN-K, bukan bidang lomba seperti Informatika. */
function rl_is_olympiad_stage(Category $category): bool
{
    return Olympiad::isStage($category);
}

/** Ujian tempat tulisan yang sedang dibuka dikelompokkan, misalnya CPNS. */
function rl_lesson_exam(): ?Category
{
    foreach (get_the_terms(get_post(), CategoryTaxonomy::NAME) ?: [] as $term) {
        $exam = Lessons::examOf($term->term_id);

        if ($exam !== null) {
            return $exam;
        }
    }

    return null;
}

/** Halaman materi untuk kategori ini. Untuk TWK dan isinya, yang terbuka adalah bagian TWK. */
function rl_lessons_url(Category $category): string
{
    $path = [...Catalog::ancestorsOf($category), $category];

    return add_query_arg(array_filter(['ujian' => $path[1]->slug ?? '', 'bidang' => $path[2]->slug ?? '']), Pages::url('materi'));
}

/** Semua materi satu bidang, misalnya TWK, atau teks kosong bila belum ada yang terbit. */
function rl_lessons_html(Category $category): string
{
    $data = Lessons::under($category);

    return $data['lessons'] === [] ? '' : View::render('materi-isi', $data);
}

/** Benar bila ujian ini sudah punya simulasi, termasuk yang masih draf. */
function rl_has_exams(Category $category): bool
{
    return ExamRepository::open(QuestionRepository::termTree($category->id), withDrafts: true) !== [];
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
