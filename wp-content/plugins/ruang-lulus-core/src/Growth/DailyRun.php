<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Support\Time;

/** Pemeriksaan SEO setiap pagi. Hanya berjalan bila admin menyalakannya. */
final class DailyRun
{
    private const string HOOK = 'rl_seo_daily';
    private const string ENABLED = 'rl_seo_enabled';
    private const string REPORT = 'rl_seo_report';
    private const string LOG = 'rl_seo_log';
    private const int LOG_LENGTH = 14;

    public static function register(): void
    {
        add_action(self::HOOK, static fn () => self::isEnabled() && self::run());
    }

    public static function isEnabled(): bool
    {
        return (bool) get_option(self::ENABLED);
    }

    public static function toggle(bool $enabled): void
    {
        update_option(self::ENABLED, $enabled ? 1 : 0);
        $enabled ? self::schedule() : self::unschedule();
    }

    public static function schedule(): void
    {
        if (self::isEnabled() && ! wp_next_scheduled(self::HOOK)) {
            $morning = current_datetime()->setTime(5, 0);
            $first = $morning > current_datetime() ? $morning : $morning->modify('+1 day');
            wp_schedule_event($first->getTimestamp(), 'daily', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /** Memeriksa situs dan menyimpan hasilnya. Pengiriman ke mesin pencari hanya dilakukan bila alatnya menyala. */
    public static function run(): void
    {
        $pages = SitePages::all();
        $findings = SiteAudit::run($pages);
        ['sent' => $sent, 'note' => $note] = self::isEnabled()
            ? IndexNow::submit($pages)
            : ['sent' => 0, 'note' => 'Tidak dikirim, karena alat harian sedang mati.'];
        $now = Time::now();

        update_option(self::REPORT, ['at' => $now, 'pages' => count($pages), 'findings' => $findings, 'topics' => TopicIdeas::next()], false);
        update_option(self::LOG, array_slice([
            ['at' => $now, 'pages' => count($pages), 'findings' => count($findings), 'sent' => $sent, 'note' => $note],
            ...self::log(),
        ], 0, self::LOG_LENGTH), false);
    }

    /** @return array{at: string, pages: int, findings: list<array{title: string, help: string, isImportant: bool, pages: list<array{name: string, url: string}>, action?: string}>, topics: list<array{phrase: string, exam: string, impressions: int}>}|null */
    public static function report(): ?array
    {
        return get_option(self::REPORT) ?: null;
    }

    /** @return list<array{at: string, pages: int, findings: int, sent: int, note: string}> */
    public static function log(): array
    {
        return (array) get_option(self::LOG, []);
    }

    public static function nextRun(): ?int
    {
        return wp_next_scheduled(self::HOOK) ?: null;
    }

    /** Jadwal WordPress butuh pengunjung. Bila jadwalnya lewat lebih dari sehari, ada yang perlu diperiksa. */
    public static function isLate(): bool
    {
        return self::isEnabled() && (self::nextRun() ?? 0) < time() - DAY_IN_SECONDS;
    }

    /**
     * Paling banyak tiga pekerjaan untuk hari ini: masalah penting, kata kunci yang hampir naik, lalu satu materi baru.
     *
     * @return list<array{title: string, help: string, url: string}>
     */
    public static function tasks(): array
    {
        $report = self::report();

        if ($report === null) {
            return [];
        }

        $asTask = static fn (array $finding): array => [
            'title' => $finding['title'] . (isset($finding['action']) ? '' : ": {$finding['pages'][0]['name']}"),
            'help' => $finding['help'],
            // Yang bisa dibereskan dengan satu tombol diarahkan ke daftar perbaikan, bukan ke satu halamannya.
            'url' => isset($finding['action']) ? admin_url('admin.php?page=rl-seo#rl-perbaiki') : $finding['pages'][0]['url'],
        ];
        // Catatan tanpa halaman, seperti "Situs masih di komputermu", bukan pekerjaan harian.
        $findings = array_filter($report['findings'], static fn (array $finding): bool => $finding['pages'] !== []);
        $important = array_filter($findings, static fn (array $finding): bool => $finding['isImportant']);
        $minor = array_filter($findings, static fn (array $finding): bool => ! $finding['isImportant']);
        $query = SearchQueries::opportunities(1)[0] ?? null;
        $topic = $report['topics'][0] ?? null;

        return array_slice([
            ...array_map($asTask, array_slice($important, 0, 2)),
            ...($query === null ? [] : [[
                'title' => "Naikkan halaman untuk kata kunci \"{$query['query']}\"",
                'help' => 'Halamanmu sudah muncul di posisi ' . number_format_i18n($query['position'], 1) . '. Tambahkan bagian yang menjawab pencarian itu, dan sebut kata kuncinya di judul bila cocok.',
                'url' => '',
            ]]),
            ...($topic === null ? [] : [[
                'title' => "Tulis {$topic['phrase']}",
                'help' => 'Topik ini belum punya materi. Tulis untuk pembaca dulu: penjelasan singkat, contoh soal, lalu pembahasannya.',
                'url' => admin_url('post-new.php?post_type=rl_ilmu'),
            ]]),
            ...array_map($asTask, array_slice($minor, 0, 3)),
        ], 0, 3);
    }
}
