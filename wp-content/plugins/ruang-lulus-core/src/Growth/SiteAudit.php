<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Admin\Menu;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Support\Settings;

/**
 * Memeriksa hal yang membuat halaman sulit ditemukan atau kurang menarik di hasil pencarian.
 * Hasilnya berupa array sederhana karena disimpan di database.
 *
 * @phpstan-type Finding array{title: string, help: string, isImportant: bool, pages: list<array{name: string, url: string}>, action?: string}
 */
final class SiteAudit
{
    /** Kira-kira batas judul sebelum dipotong di hasil pencarian. */
    public const int TITLE_LENGTH = 60;

    private const int DESCRIPTION_MIN = 70;
    private const int LESSON_MIN_WORDS = 300;
    private const string STALE = '-12 months';

    /**
     * @param list<SitePage> $pages
     * @return list<Finding> Yang penting lebih dulu.
     */
    public static function run(array $pages): array
    {
        $findings = array_filter([...self::site(), ...self::closedCategories(), ...self::pages($pages)]);
        usort($findings, static fn (array $a, array $b): int => $b['isImportant'] <=> $a['isImportant']);

        return $findings;
    }

    /** Benar bila situs bisa dibuka lewat internet, bukan di komputer sendiri. */
    public static function isOnline(): bool
    {
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        return wp_get_environment_type() !== 'local'
            && str_contains($host, '.')
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && ! array_any(['.local', '.test', '.localhost', '.example', '.invalid'], static fn (string $end): bool => str_ends_with($host, $end));
    }

    /** @return list<Finding|null> */
    private static function site(): array
    {
        if (! self::isOnline()) {
            return [self::finding(
                'Situs masih di komputermu',
                'Mesin pencari baru bisa menemukannya setelah situs dipasang di hosting dengan domain sendiri. Sambil menunggu, perbaiki dulu catatan lain di bawah ini.',
                true,
            )];
        }

        return [
            get_option('blog_public') ? null : self::finding(
                'Situs disembunyikan dari mesin pencari',
                'Hapus centang "Discourage search engines" di Settings > Reading, lalu simpan.',
                true,
                [['name' => 'Buka pengaturannya', 'url' => admin_url('options-reading.php')]],
            ),
            wp_is_using_https() ? null : self::finding(
                'Situs belum memakai HTTPS',
                'Aktifkan SSL di panel hosting, lalu ubah alamat situs menjadi https di Settings > General.',
                true,
                [['name' => 'Buka pengaturannya', 'url' => admin_url('options-general.php')]],
            ),
            Settings::get('google_verification') !== '' ? null : self::finding(
                'Situs belum terhubung ke Google Search Console',
                'Daftarkan situs di search.google.com/search-console (gratis), tempel kodenya di Pengaturan, lalu kirim peta situs ' . home_url('/wp-sitemap.xml') . ' di menu Sitemaps.',
                true,
                [['name' => 'Tempel kodenya', 'url' => Menu::url('rl-pengaturan')]],
            ),
        ];
    }

    /** @return list<Finding|null> */
    private static function closedCategories(): array
    {
        $finding = self::whenAny(
            'Materinya terbit, tetapi halaman kategorinya belum masuk Google',
            'Ubah statusnya menjadi "Sudah dibuka", satu per satu atau sekaligus lewat tombol di bawah.',
            true,
            array_map(static fn (Category $category): array => [
                'name' => $category->name,
                'url' => admin_url('term.php?taxonomy=' . CategoryTaxonomy::NAME . "&tag_ID={$category->id}"),
            ], self::closedWithLessons()),
        );

        return [$finding === null ? null : $finding + ['action' => 'buka']];
    }

    /**
     * Ujian dan bidang yang materinya sudah terbit tetapi statusnya belum dibuka. Submateri seperti Pancasila tidak ikut,
     * karena isinya sudah tampil di halaman bidangnya.
     *
     * @return list<Category>
     */
    private static function closedWithLessons(): array
    {
        $closed = [];

        foreach (get_posts(['post_type' => Article::NAME, 'numberposts' => -1]) as $post) {
            foreach (get_the_terms($post, CategoryTaxonomy::NAME) ?: [] as $term) {
                $category = Catalog::find($term->term_id);

                foreach ($category === null ? [] : array_slice([...Catalog::ancestorsOf($category), $category], 1, 2) as $step) {
                    if ($step->status !== CategoryStatus::Open) {
                        $closed[$step->id] = $step;
                    }
                }
            }
        }

        return array_values($closed);
    }

    /** @return int Jumlah kategori yang dibuka. */
    public static function openCategories(): int
    {
        $closed = self::closedWithLessons();

        foreach ($closed as $category) {
            update_term_meta($category->id, CategoryTaxonomy::META_STATUS, CategoryStatus::Open->value);
        }

        Catalog::forget();

        return count($closed);
    }

    /**
     * @param list<SitePage> $pages
     * @return list<Finding|null>
     */
    private static function pages(array $pages): array
    {
        $only = static fn (callable $matches): array => array_map(
            static fn (SitePage $page): array => ['name' => $page->name, 'url' => $page->editUrl],
            array_values(array_filter($pages, $matches)),
        );
        $titles = array_count_values(array_map(static fn (SitePage $page): string => mb_strtolower($page->title), $pages));
        $isText = static fn (SitePage $page): bool => $page->postId > 0 && get_post_type($page->postId) !== 'page';
        $stale = gmdate('Y-m-d H:i:s', (int) strtotime(self::STALE));

        return [
            self::whenAny(
                'Belum punya deskripsi',
                'Tulis satu atau dua kalimat yang menjelaskan isi halaman. Untuk materi, isi panel Excerpt (Kutipan). Untuk kategori, isi Deskripsi SEO.',
                true,
                $only(static fn (SitePage $page): bool => $page->description === ''),
            ),
            self::whenAny(
                'Judulnya sama dengan halaman lain',
                'Bedakan judulnya supaya mesin pencari tahu halaman mana yang paling cocok.',
                true,
                $only(static fn (SitePage $page): bool => $titles[mb_strtolower($page->title)] > 1),
            ),
            self::whenAny(
                'Judul terlalu panjang',
                'Judul di atas ' . self::TITLE_LENGTH . ' huruf biasanya terpotong. Taruh kata yang paling dicari di depan.',
                false,
                $only(static fn (SitePage $page): bool => mb_strlen($page->title) > self::TITLE_LENGTH),
            ),
            self::whenAny(
                'Deskripsi terlalu pendek',
                'Lengkapi sampai 100 hingga 160 huruf: sebutkan ujiannya, isinya, dan manfaatnya untuk pembaca.',
                false,
                $only(static fn (SitePage $page): bool => $page->description !== '' && mb_strlen($page->description) < self::DESCRIPTION_MIN),
            ),
            self::whenAny(
                'Isi materi masih tipis',
                'Kurang dari ' . self::LESSON_MIN_WORDS . ' kata. Tambahkan contoh soal, langkah pengerjaan, atau kesalahan yang sering terjadi, selama memang membantu pembaca.',
                false,
                $only(static fn (SitePage $page): bool => $isText($page) && $page->words < self::LESSON_MIN_WORDS),
            ),
            self::whenAny(
                'Gambar tanpa teks pengganti',
                'Klik gambarnya di editor, lalu isi Alternative text dengan penjelasan singkat gambar itu.',
                false,
                $only(static fn (SitePage $page): bool => $page->postId > 0 && self::hasImageWithoutAlt((string) get_post_field('post_content', $page->postId))),
            ),
            self::whenAny(
                'Lebih dari setahun tidak diperbarui',
                'Cocokkan lagi dengan kisi-kisi dan peraturan terbaru, lalu perbarui bila ada yang berubah.',
                false,
                $only(static fn (SitePage $page): bool => $isText($page) && $page->changed < $stale),
            ),
        ];
    }

    private static function hasImageWithoutAlt(string $content): bool
    {
        preg_match_all('/<img\b[^>]*>/i', $content, $images);

        return array_any($images[0], static fn (string $image): bool => preg_match('/\salt=/i', $image) !== 1);
    }

    /**
     * @param list<array{name: string, url: string}> $pages
     * @return Finding|null
     */
    private static function whenAny(string $title, string $help, bool $isImportant, array $pages): ?array
    {
        return $pages === [] ? null : self::finding($title, $help, $isImportant, $pages);
    }

    /**
     * @param list<array{name: string, url: string}> $pages
     * @return Finding
     */
    private static function finding(string $title, string $help, bool $isImportant, array $pages = []): array
    {
        return compact('title', 'help', 'isImportant', 'pages');
    }
}
