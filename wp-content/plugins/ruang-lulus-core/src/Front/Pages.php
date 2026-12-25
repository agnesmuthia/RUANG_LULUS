<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use WP_Post;

/** Halaman WordPress yang dibutuhkan plugin. Judul dan teksnya boleh diedit admin, shortcode-nya jangan dihapus. */
final class Pages
{
    private const string OPTION = 'rl_pages';

    /** Halaman pribadi atau berisi formulir: tidak boleh disimpan cache dan tidak diindeks Google. */
    public const array PRIVATE_PAGES = ['daftar', 'masuk', 'verifikasi', 'dasbor', 'profil', 'ujian', 'hasil', 'kontak', 'langganan', 'e-book-saya', 'perkembangan', 'jalur-belajar', 'soal-tersimpan', 'laporan-belajar', 'pencapaian', 'papan-peringkat', 'asisten'];

    /** Halaman yang hanya bisa dibuka setelah masuk. */
    public const array MEMBER_PAGES = ['dasbor', 'profil', 'ujian', 'hasil', 'langganan', 'e-book-saya', 'perkembangan', 'jalur-belajar', 'soal-tersimpan', 'laporan-belajar', 'pencapaian', 'papan-peringkat', 'asisten'];

    private const array DEFINITIONS = [
        // Daftar ruang dan hasil pencarian ditampilkan tema lewat page-ruang.php.
        'ruang' => ['Semua Ruang', '', 'publish'],
        'simulasi' => ['Simulasi dan latihan', '[rl_simulasi]', 'publish'],
        'ujian' => ['Ujian', '[rl_ujian]', 'publish'],
        'hasil' => ['Hasil', '[rl_hasil]', 'publish'],
        'materi' => ['Materi', '[rl_materi]', 'publish'],
        'kontak' => ['Hubungi kami', '[rl_kontak]', 'publish'],
        'daftar' => ['Daftar', '[rl_daftar]', 'publish'],
        'masuk' => ['Masuk', '[rl_masuk]', 'publish'],
        'verifikasi' => ['Verifikasi Akun', '[rl_verifikasi]', 'publish'],
        'langganan' => ['Langganan', '[rl_langganan]', 'publish'],
        'e-book-saya' => ['E-book Saya', '[rl_ebook_saya]', 'publish'],
        'dasbor' => ['Dasbor', '[rl_dasbor]', 'publish'],
        'perkembangan' => ['Perkembangan belajar', '[rl_perkembangan]', 'publish'],
        'jalur-belajar' => ['Jalur belajar', '[rl_jalur]', 'publish'],
        'soal-tersimpan' => ['Soal tersimpan', '[rl_tersimpan]', 'publish'],
        'laporan-belajar' => ['Laporan belajar', '[rl_laporan]', 'publish'],
        'pencapaian' => ['Pencapaian', '[rl_pencapaian]', 'publish'],
        'papan-peringkat' => ['Papan peringkat', '[rl_peringkat]', 'publish'],
        'asisten' => ['Asisten belajar', '[rl_asisten]', 'publish'],
        'profil' => ['Profil', '[rl_profil]', 'publish'],
        // Panduan SKD CPNS. Isinya dibuat src/Guide/CivilGuide.php.
        'contoh-soal-twk-cpns' => ['Contoh Soal TWK CPNS 2026 dan Pembahasan', '[rl_contoh_soal bidang="twk"]', 'publish'],
        'contoh-soal-tiu-cpns' => ['Contoh Soal TIU CPNS 2026 dan Pembahasan', '[rl_contoh_soal bidang="tiu"]', 'publish'],
        'contoh-soal-tkp-cpns' => ['Contoh Soal TKP CPNS 2026 dan Skor Jawabannya', '[rl_contoh_soal bidang="tkp"]', 'publish'],
        'kisi-kisi-skd-cpns' => ['Kisi-kisi SKD CPNS 2026: TWK, TIU, dan TKP', '[rl_kisi_kisi]', 'publish'],
        'passing-grade-skd-cpns' => ['Passing Grade SKD CPNS 2026 dan Cara Hitung Nilai', '[rl_passing_grade]', 'publish'],
        'tentang' => ['Belajar dari soal yang jelas asalnya', 'file:tentang', 'publish'],
        // Dua halaman ini berisi draf hukum yang harus dibaca dan dilengkapi admin sebelum diterbitkan.
        'kebijakan-privasi' => ['Kebijakan Privasi', 'file:kebijakan-privasi', 'draft'],
        'syarat-layanan' => ['Syarat Layanan', 'file:syarat-layanan', 'draft'],
    ];

    /** Kalimat pembuka di bawah judul, diedit lewat panel Kutipan pada editor halaman. */
    private const array EXCERPTS = [
        'ruang' => 'Cari ujianmu, atau masuk lewat salah satu ruang di bawah ini.',
        'simulasi' => 'Kerjakan simulasi CAT CPNS dengan waktu sungguhan, atau kuatkan satu materi TWK, TIU, dan TKP lewat latihan singkat dengan pembahasan.',
        'materi' => 'Pelajari dulu sebelum mengerjakan soal. Materinya disusun per ujian dan per bidang, dari yang paling dasar.',
        'contoh-soal-twk-cpns' => 'Baca contoh soal TWK CPNS 2026 tentang nasionalisme, integritas, bela negara, dan Pancasila, lengkap dengan kunci, pembahasan, dan sumbernya.',
        'contoh-soal-tiu-cpns' => 'Baca contoh soal TIU CPNS 2026: silogisme, deret angka, soal cerita, dan figural, lengkap dengan kunci, langkah pengerjaan, dan cara cepatnya.',
        'contoh-soal-tkp-cpns' => 'Baca contoh soal TKP CPNS 2026 tentang pelayanan publik, jejaring kerja, dan profesionalisme, lengkap dengan skor dan alasan setiap pilihan.',
        'kisi-kisi-skd-cpns' => 'Daftar materi resmi TWK, TIU, dan TKP untuk SKD CPNS 2026, jumlah soal, waktu, dan nilai maksimalnya menurut KepmenPANRB Nomor 674 Tahun 2026.',
        'passing-grade-skd-cpns' => 'Passing grade SKD CPNS 2026: TWK 65, TIU 80, TKP 166. Hitung nilaimu, lihat aturan formasi khusus, dan ketahui berapa soal yang harus benar.',
        'tentang' => 'Ruang Lulus adalah tempat latihan untuk CPNS, TKA, UTBK, beasiswa, dan ujian lain di Indonesia. Halaman ini menjelaskan kenapa kami membuatnya.',
    ];

    public static function register(): void
    {
        add_action('init', static fn () => add_post_type_support('page', 'excerpt'));
        add_action('template_redirect', self::protectFromCache(...), 1);
        add_filter('wp_robots', static fn (array $robots): array
            => self::isPrivate() ? ['noindex' => true, 'follow' => true] : $robots);
        add_filter('wp_sitemaps_posts_query_args', self::sitemapArgs(...), 10, 2);
    }

    /** Membuat halaman yang belum pernah dibuat. Halaman yang sudah ada tidak diubah. */
    public static function install(): void
    {
        $pages = self::renameRequestPage((array) get_option(self::OPTION, []));

        foreach (self::DEFINITIONS as $slug => [$title, $content, $status]) {
            if (isset($pages[$slug])) {
                continue;
            }

            $existing = get_page_by_path($slug);

            $pages[$slug] = $existing instanceof WP_Post ? $existing->ID : wp_insert_post([
                'post_type' => 'page',
                'post_title' => $title,
                'post_name' => $slug,
                'post_status' => $status,
                'post_content' => match (true) {
                    $content === '' => '',
                    str_starts_with($content, 'file:')
                        => (string) file_get_contents(RL_CORE_DIR . '/data/' . substr($content, 5) . '.html'),
                    default => "<!-- wp:shortcode -->{$content}<!-- /wp:shortcode -->",
                },
                'post_excerpt' => self::EXCERPTS[$slug] ?? '',
                'comment_status' => 'closed',
                'ping_status' => 'closed',
            ]);
        }

        update_option(self::OPTION, $pages);

        // Jumlah ruang bertambah, jadi kalimat bawaan lama diganti selama belum diedit admin.
        $rooms = get_post($pages['ruang']);

        if ($rooms?->post_excerpt === 'Cari ujianmu, atau masuk lewat salah satu dari delapan ruang di bawah ini.') {
            wp_update_post(['ID' => $rooms->ID, 'post_excerpt' => self::EXCERPTS['ruang']]);
        }

        // Instalasi WordPress baru sudah menunjuk draf bawaan berbahasa Inggris, jadi diganti selama belum terbit.
        if (get_privacy_policy_url() === '') {
            update_option('wp_page_for_privacy_policy', $pages['kebijakan-privasi']);
        }
    }

    /**
     * Versi 0.3.0 membuat halaman "Minta contoh soal". Halaman itu sekarang menjadi "Hubungi kami".
     *
     * @param array<string, int> $pages
     * @return array<string, int>
     */
    private static function renameRequestPage(array $pages): array
    {
        $page = get_post($pages['minta-soal'] ?? 0);

        if (isset($pages['minta-soal']) && ! isset($pages['kontak']) && $page instanceof WP_Post) {
            $pages['kontak'] = $page->ID;
            wp_update_post([
                'ID' => $page->ID,
                'post_name' => 'kontak',
                'post_title' => $page->post_title === 'Minta contoh soal' ? 'Hubungi kami' : $page->post_title,
                'post_content' => str_replace('[rl_minta_soal]', '[rl_kontak]', $page->post_content),
            ]);
        }

        unset($pages['minta-soal']);

        return $pages;
    }

    public static function id(string $slug): int
    {
        return (int) (get_option(self::OPTION, [])[$slug] ?? 0);
    }

    public static function url(string $slug): string
    {
        return get_permalink(self::id($slug)) ?: home_url("/{$slug}/");
    }

    public static function is(string $slug): bool
    {
        $id = self::id($slug);

        return $id > 0 && is_page($id);
    }

    public static function isPrivate(): bool
    {
        return array_any(self::PRIVATE_PAGES, self::is(...));
    }

    private static function protectFromCache(): void
    {
        if (! self::isPrivate()) {
            return;
        }

        // Dikenali oleh plugin cache populer seperti LiteSpeed Cache dan WP Super Cache.
        defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
        nocache_headers();
        // Tautan verifikasi memuat token, jadi alamatnya tidak boleh ikut terkirim ke situs lain.
        header('Referrer-Policy: no-referrer');
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private static function sitemapArgs(array $args, string $postType): array
    {
        if ($postType === 'page') {
            $args['post__not_in'] = array_map(self::id(...), self::PRIVATE_PAGES);
        }

        return $args;
    }
}
