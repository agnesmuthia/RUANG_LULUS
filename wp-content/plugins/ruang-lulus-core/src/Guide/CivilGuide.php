<?php

declare(strict_types=1);

namespace RuangLulus\Core\Guide;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Exams\QuickTry;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\JobLessons;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Support\Time;

/** Panduan SKD CPNS: contoh soal, kisi-kisi, passing grade, dan kalkulator nilai. Faktanya ada di data/skd-cpns.php. */
final class CivilGuide
{
    /** Alamat halaman, lalu nama singkatnya untuk tautan. */
    public const array PAGES = [
        'contoh-soal-twk-cpns' => 'Contoh soal TWK',
        'contoh-soal-tiu-cpns' => 'Contoh soal TIU',
        'contoh-soal-tkp-cpns' => 'Contoh soal TKP',
        'kisi-kisi-skd-cpns' => 'Kisi-kisi SKD',
        'passing-grade-skd-cpns' => 'Passing grade SKD',
    ];

    public static function register(): void
    {
        add_shortcode('rl_contoh_soal', static function (array|string $attributes): string {
            $field = sanitize_key(((array) $attributes)['bidang'] ?? '');

            return isset(self::facts()['sections'][$field])
                ? View::render('contoh-soal', ['field' => $field, 'questions' => self::samples($field)])
                : '';
        });
        add_shortcode('rl_kisi_kisi', static fn (): string => View::render('kisi-kisi'));
        add_shortcode('rl_passing_grade', static fn (): string => View::render('passing-grade'));
    }

    /** @return array<string, mixed> Isi data/skd-cpns.php. */
    public static function facts(): array
    {
        static $facts;

        return $facts ??= require RL_CORE_DIR . '/data/skd-cpns.php';
    }

    /** Kategori CPNS, atau null bila disembunyikan admin. */
    public static function exam(): ?Category
    {
        return Catalog::find((int) (get_option('rl_seeded_categories', [])['asn/cpns'] ?? 0));
    }

    /**
     * Isi menu CPNS di kepala situs: dua tahap tesnya, dengan jumlah paket terbit yang bisa dibuka pengguna ini, lalu materinya.
     *
     * @return list<array{title: string, category: ?Category, url: string, note: string}> Kategori materi kosong, karena halamannya bukan halaman ujian.
     */
    public static function menu(int $userId): array
    {
        global $wpdb;

        $basic = self::exam();
        $field = Catalog::find(JobLessons::rootId());

        if ($basic === null || $field === null) {
            return [];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT term_id, COUNT(*) AS total, SUM(min_tier <= %d) AS opened FROM %i WHERE status = 'published' AND packet <> '' GROUP BY term_id",
            MembershipAccess::tierFor($userId, $basic->id)->value,
            Table::Exams->name(),
        ));
        $jobs = JobExams::termIds();
        $note = static function (callable $isIncluded) use ($rows): string {
            $packages = array_filter($rows, static fn (object $row): bool => $isIncluded((int) $row->term_id));
            $opened = (int) array_sum(array_column($packages, 'opened'));

            return match (true) {
                $packages === [] => 'Segera hadir',
                $opened > 0 => "{$opened} paket terbuka",
                default => 'Khusus member',
            };
        };

        // SKD langsung membuka simulasi gratis yang bisa dikerjakan tanpa masuk, lalu paket lain ada di bawahnya.
        $start = self::trialExam() === null ? '#paket' : '#coba';

        return [
            ['title' => 'SKD', 'category' => $basic, 'url' => $basic->url . $start, 'note' => $note(static fn (int $termId): bool => $termId === $basic->id)],
            ['title' => 'SKB', 'category' => $field, 'url' => $field->url, 'note' => $note(static fn (int $termId): bool => in_array($termId, $jobs, true))],
            ['title' => 'Materi', 'category' => null, 'url' => add_query_arg('ujian', $basic->slug, Pages::url('materi')), 'note' => 'SKD dan SKB'],
        ];
    }

    public static function field(string $slug): ?Category
    {
        return Catalog::find((int) (get_option('rl_seeded_categories', [])["asn/cpns/{$slug}"] ?? 0));
    }

    /** Bidang untuk halaman contoh soal, misalnya "twk", atau null untuk halaman lain. */
    public static function sampleField(string $page): ?string
    {
        return preg_match('/^contoh-soal-(twk|tiu|tkp)-cpns$/', $page, $match) === 1 ? $match[1] : null;
    }

    /** Alamat halaman panduan dari id halaman WordPress, atau null bila bukan halaman panduan. */
    public static function pageOf(int $postId): ?string
    {
        return $postId === 0 ? null : array_find(array_keys(self::PAGES), static fn (string $page): bool => Pages::id($page) === $postId);
    }

    /** @return array<string, string> Halaman yang terbit dan sudah berisi: nama singkat, lalu alamatnya. */
    public static function links(): array
    {
        $links = [];

        foreach (self::PAGES as $page => $name) {
            $field = self::sampleField($page);

            if (get_post_status(Pages::id($page)) === 'publish' && ($field === null || self::samples($field) !== [])) {
                $links[$name] = Pages::url($page);
            }
        }

        return $links;
    }

    /**
     * Soal yang sama dengan simulasi singkat, karena kuncinya memang sudah terbuka untuk semua orang.
     * Soal paket member tidak pernah sampai ke sini, begitu juga soal yang belum terbit.
     *
     * @return list<object>
     */
    public static function samples(string $field): array
    {
        static $sections;

        $category = self::field($field);

        if ($category === null) {
            return [];
        }

        $sections ??= array_column(($exam = self::trialExam()) === null ? [] : QuickTry::sections($exam), 'questions', 'id');

        return $sections[$category->id] ?? [];
    }

    /** Paket gratis yang sudah terbit. Draf tidak dipakai, supaya judul dan daftar isi sama untuk tim dan pengunjung. */
    public static function trialExam(): ?object
    {
        $exam = ($category = self::exam()) === null ? null : QuickTry::examFor($category->id);

        return $exam?->status === ExamStatus::Published->value ? $exam : null;
    }

    /** Contoh: "2 sampai 21 Februari 2027", atau teks kosong setelah lewat. */
    public static function schedule(): string
    {
        ['from' => $from, 'to' => $to] = self::facts()['schedule'];

        if (current_time('Y-m-d') > $to) {
            return '';
        }

        // Pukul 05.00 UTC selalu jatuh di hari yang sama pada semua zona waktu Indonesia.
        return Time::show("{$from} 05:00", substr($from, 0, 7) === substr($to, 0, 7) ? 'j' : 'j F') . ' sampai ' . Time::show("{$to} 05:00", 'j F Y');
    }

    /** Tanggal terakhir angkanya dicocokkan dengan peraturan. */
    public static function checkedOn(): string
    {
        return Time::show(self::facts()['checked'] . ' 05:00', 'j F Y');
    }

    /** Nilai tertinggi: setiap soal bernilai paling banyak 5. */
    public static function maximum(?string $field = null): int
    {
        $sections = self::facts()['sections'];

        return 5 * ($field === null ? array_sum(array_column($sections, 'questions')) : $sections[$field]['questions']);
    }

    /** @return array<string, string> Angka penting untuk kepala halaman CPNS. */
    public static function highlights(): array
    {
        $facts = self::facts();

        return array_filter([
            'Jumlah soal' => array_sum(array_column($facts['sections'], 'questions')) . ' soal',
            'Waktu' => "{$facts['minutes']} menit",
            'Passing grade' => implode(' / ', array_column($facts['sections'], 'threshold')),
            'Jadwal SKD' => self::schedule(),
        ]);
    }

    /** Judul dan deskripsi hasil pencarian untuk halaman CPNS dan bidangnya, hanya bila isinya memang sudah ada. */
    public static function searchTitle(Category $category): string
    {
        $year = self::facts()['year'];

        return match (true) {
            $category->id === self::exam()?->id && self::trialExam() !== null => "Simulasi CAT CPNS {$year} Gratis dan Latihan Soal SKD",
            self::isField($category) && Lessons::exist($category) => "Materi {$category->name} CPNS {$year} dan Latihan Soal",
            default => '',
        };
    }

    /** TWK, TIU, atau TKP. */
    public static function isField(Category $category): bool
    {
        return array_any(array_keys(self::facts()['sections']), static fn (string $slug): bool => self::field($slug)?->id === $category->id);
    }

    public static function searchDescription(Category $category): string
    {
        $year = self::facts()['year'];

        return $category->id === self::exam()?->id && self::trialExam() !== null
            ? "Coba simulasi CAT CPNS {$year} gratis tanpa daftar: soal TWK, TIU, dan TKP dengan nilai dan pembahasan. Lanjutkan dengan paket lengkap 110 soal, 100 menit."
            : '';
    }

    /** Baris sumber resmi di bawah tabel dan kalkulator. */
    public static function source(): string
    {
        $facts = self::facts();

        return sprintf(
            '<p class="rl-asal-data">Sumber: <a href="%s" target="_blank" rel="noopener">%s</a>. Diperiksa %s. Selalu cocokkan dengan pengumuman resmi.</p>',
            esc_url($facts['url']),
            esc_html($facts['rule']),
            esc_html(self::checkedOn()),
        );
    }
}
