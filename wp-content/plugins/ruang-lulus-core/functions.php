<?php

/** Fungsi pendek untuk dipakai tema. Tema sebaiknya hanya memakai fungsi di file ini. */

declare(strict_types=1);

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategorySeo;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Catalog\Olympiad;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\Shortcodes;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Growth\ArticleExtras;
use RuangLulus\Core\Growth\Keywords;
use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Sources\SourceRepository;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\Offer;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

/** @return list<array{name: string, title: string, text: string, packets: int, isFree: bool, links: list<array{phrase: string, url: string, isReady: bool}>}> Ujian yang soalnya sudah terbit, dengan kata yang biasa diketik orang. */
function rl_keyword_groups(): array
{
    return Keywords::ready();
}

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

/** Materi untuk halaman ujian atau bidang, lengkap dengan pilihan bidangnya. Teks kosong bila belum ada yang terbit. */
function rl_lessons_html(Category $category): string
{
    $section = Lessons::section($category);

    if ($section === null) {
        return '';
    }

    ['exam' => $exam, 'fields' => $fields, 'active' => $active] = $section;
    $job = JobLessons::page($category);
    $links = ['exam' => $exam, 'fields' => $fields, 'currentId' => $active['category']->id];
    $next = View::render('lanjut-materi', [...$links, 'url' => static fn (Category $field): string => "{$field->url}#materi"]);

    return (count($fields) > 1 ? View::render('bidang-materi', $links) : '')
        . ($job === null ? View::render('materi-isi', $active) : View::render('materi-jabatan', $job))
        . ($next === '' ? '' : "<p class=\"rl-materi-lanjut\">{$next}</p>");
}

/** Benar bila ujian ini sudah punya simulasi, termasuk yang masih draf. */
function rl_has_exams(Category $category): bool
{
    return JobLessons::includes($category)
        ? JobExams::of($category, Capability::ManageQuestions->allowed()) !== []
        : ExamRepository::open(QuestionRepository::termTree($category->id), withDrafts: true) !== [];
}

/** Judul besar halaman kategori. Halaman CPNS menyebut yang bisa dikerjakan di sana. */
function rl_category_heading(Category $category): string
{
    $year = CivilGuide::facts()['year'];

    return JobLessons::heading($category) ?: match (true) {
        $category->id === CivilGuide::exam()?->id && CivilGuide::trialExam() !== null => (Lessons::exist($category) ? 'Materi dan simulasi' : 'Simulasi') . " CAT CPNS {$year}",
        CivilGuide::isField($category) && Lessons::exist($category) => "Materi {$category->name} CPNS {$year}",
        default => $category->name,
    };
}

/** @return array<string, string> Jumlah soal, waktu, passing grade, dan jadwal. Kosong untuk ujian selain CPNS. */
function rl_exam_highlights(Category $category): array
{
    return $category->id === CivilGuide::exam()?->id ? CivilGuide::highlights() : [];
}

/** Kalkulator nilai, panduan, dan tanya jawab di bawah paket soal CPNS. Kosong untuk ujian lain. */
function rl_exam_guide_html(Category $category): string
{
    return $category->id === CivilGuide::exam()?->id ? View::render('panduan-cpns') : '';
}

/** @return array<string, string> Halaman panduan CPNS yang sudah terbit: nama, lalu alamatnya. */
function rl_guide_links(): array
{
    return CivilGuide::links();
}

/** Ujian dari halaman panduan yang sedang dibuka, atau null untuk halaman lain. */
function rl_guide_exam(): ?Category
{
    return is_page() && CivilGuide::pageOf(get_queried_object_id()) !== null ? CivilGuide::exam() : null;
}

/**
 * Pilihan di menu CPNS: SKD dan SKB, dengan jumlah paket yang bisa dibuka pengunjung ini. Kosong selama paket SKD belum terbit.
 *
 * @return list<array{title: string, category: Category, note: string}>
 */
function rl_civil_menu(): array
{
    return CivilGuide::menu(get_current_user_id());
}

/** @return list<Ebook> E-book terbit, yang terbaru lebih dulu. */
function rl_ebooks(int $limit = -1): array
{
    return EbookRepository::published($limit);
}

/** @return list<Ebook> */
function rl_related_ebooks(Ebook $ebook): array
{
    return EbookRepository::related($ebook);
}

function rl_current_ebook(): ?Ebook
{
    return is_singular(EbookType::NAME) ? EbookRepository::find(get_queried_object_id()) : null;
}

/** Tombol beli atau unduh untuk pengunjung ini. */
function rl_ebook_offer(Ebook $ebook): Offer
{
    return Offer::for($ebook, get_current_user_id());
}

function rl_ebook_gift(Ebook $article): ?Ebook
{
    return ArticleExtras::giftFor($article);
}

function rl_share_html(string $title, string $url): string
{
    return ArticleExtras::shareButtons($title, $url);
}

function rl_newsletter_html(): string
{
    return ArticleExtras::newsletterForm();
}

function rl_ebooks_url(): string
{
    return EbookType::url();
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
