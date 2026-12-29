<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Growth\DailyRun;
use RuangLulus\Core\Growth\Keywords;
use RuangLulus\Core\Growth\SearchQueries;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;
use RuntimeException;

/** Halaman RUANG LULUS > SEO Harian, dan ringkasannya di Dashboard wp-admin. */
final class GrowthPage
{
    public const string SLUG = 'rl-seo';

    private const int PAGES_SHOWN = 10;

    public static function register(): void
    {
        add_action('admin_post_rl_seo', self::handle(...));
        add_action('admin_post_rl_seo_queries', self::import(...));
        add_action('wp_dashboard_setup', static function (): void {
            if (Capability::ManageSettings->allowed()) {
                wp_add_dashboard_widget('rl-seo', 'SEO Harian RUANG LULUS', self::widget(...));
            }
        });
    }

    public static function render(): void
    {
        $report = DailyRun::report();
        ?>
        <div class="wrap rl-admin">
            <h1>SEO Harian</h1>
            <?php Notice::show(); ?>
            <div class="rl-admin-grid is-dua">
                <?php
                self::status();
                self::tasks();

                if ($report !== null) {
                    self::findings($report['findings']);
                    self::queries();
                    self::topics($report['topics']);
                    self::log();
                }

                self::keywords();
                self::help();
                ?>
            </div>
        </div>
        <?php
    }

    public static function handle(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_seo');

        $action = sanitize_key(wp_unslash($_POST['tindakan'] ?? ''));

        if (in_array($action, ['nyala', 'mati'], true)) {
            DailyRun::toggle($action === 'nyala');
            AuditLog::record($action === 'nyala' ? 'seo_on' : 'seo_off');
        }

        $opened = $action === 'buka' ? SiteAudit::openCategories() : 0;

        if ($action !== 'mati') {
            DailyRun::run();
        }

        Notice::flash(match ($action) {
            'nyala' => 'SEO harian menyala. Pemeriksaan pertama sudah selesai, berikutnya berjalan setiap pagi.',
            'mati' => 'SEO harian dimatikan. Hasil terakhir tetap tersimpan.',
            'buka' => "{$opened} kategori dibuka dan boleh masuk Google.",
            default => 'Pemeriksaan selesai.',
        });
        self::back();
    }

    public static function import(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_seo_queries');

        $file = (string) ($_FILES['file']['tmp_name'] ?? '');

        try {
            $total = is_uploaded_file($file) ? SearchQueries::import($file) : throw new RuntimeException('File belum terunggah. Pilih filenya lagi.');
            DailyRun::run();
            Notice::flash("{$total} kata kunci disimpan.");
        } catch (RuntimeException $error) {
            Notice::flash($error->getMessage(), isError: true);
        }

        self::back();
    }

    private static function back(): never
    {
        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    private static function status(): void
    {
        $isEnabled = DailyRun::isEnabled();
        $report = DailyRun::report();
        $next = DailyRun::nextRun();
        ?>
        <section class="card">
            <h2>Alat harian</h2>
            <p class="rl-number"><?php echo $isEnabled ? 'Menyala' : 'Mati'; ?></p>
            <?php if ($report !== null) : ?>
                <p>Terakhir diperiksa <?php echo esc_html(Time::show($report['at'], 'j F Y, H.i')); ?>, <?php echo esc_html(number_format_i18n($report['pages'])); ?> halaman.</p>
            <?php endif; ?>
            <?php if (DailyRun::isLate()) : ?>
                <p><strong>Jadwalnya terlewat.</strong> WordPress menjalankan jadwal saat ada pengunjung. Di hosting, pasang Cron Job untuk wp-cron.php supaya selalu tepat waktu.</p>
            <?php elseif ($isEnabled && $next !== null) : ?>
                <p>Berikutnya <?php echo esc_html(Time::show(gmdate(Time::DB_FORMAT, $next), 'j F Y, H.i')); ?>.</p>
            <?php elseif (! $isEnabled) : ?>
                <p>Bila dinyalakan, setiap pagi alat ini memeriksa semua halaman, mengabarkan halaman baru ke mesin pencari, dan memilih pekerjaan untuk hari itu.</p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rl_seo">
                <?php wp_nonce_field('rl_seo'); ?>
                <button class="button <?php echo $isEnabled ? '' : 'button-primary'; ?>" name="tindakan" value="<?php echo $isEnabled ? 'mati' : 'nyala'; ?>"><?php echo $isEnabled ? 'Matikan' : 'Nyalakan'; ?></button>
                <button class="button <?php echo $isEnabled ? 'button-primary' : ''; ?>" name="tindakan" value="periksa">Periksa sekarang</button>
            </form>
        </section>
        <?php
    }

    private static function tasks(): void
    {
        ?>
        <section class="card">
            <h2>Kerjakan hari ini</h2>
            <?php self::taskList(); ?>
        </section>
        <?php
    }

    private static function taskList(): void
    {
        $tasks = DailyRun::tasks();

        if ($tasks === []) {
            echo '<p>' . (DailyRun::report() === null ? 'Klik <strong>Periksa sekarang</strong> untuk mendapat daftar pekerjaan pertama.' : 'Tidak ada yang mendesak. Semua halaman sudah rapi.') . '</p>';

            return;
        }

        echo '<ol>';

        foreach ($tasks as $task) {
            printf(
                '<li><strong>%s</strong><br>%s%s</li>',
                esc_html($task['title']),
                esc_html($task['help']),
                $task['url'] === '' ? '' : sprintf(' <a href="%s">Kerjakan</a>', esc_url($task['url'])),
            );
        }

        echo '</ol>';
    }

    /** @param list<array{title: string, help: string, isImportant: bool, pages: list<array{name: string, url: string}>, action?: string}> $findings */
    private static function findings(array $findings): void
    {
        ?>
        <section class="card rl-admin-wide" id="rl-perbaiki">
            <h2>Yang perlu diperbaiki</h2>
            <?php if ($findings === []) : ?>
                <p>Tidak ada masalah yang ditemukan.</p>
            <?php endif; ?>
            <?php foreach ($findings as $finding) : ?>
                <details class="rl-temuan">
                    <summary>
                        <strong><?php echo esc_html($finding['title']); ?></strong>
                        <?php if (count($finding['pages']) > 1) : ?>
                            <?php echo esc_html(count($finding['pages']) . ' halaman'); ?>
                        <?php endif; ?>
                        <?php if ($finding['isImportant']) : ?>
                            <span class="rl-badge">Penting</span>
                        <?php endif; ?>
                    </summary>
                    <p><?php echo esc_html($finding['help']); ?></p>
                    <ul class="ul-disc">
                        <?php foreach (array_slice($finding['pages'], 0, self::PAGES_SHOWN) as $page) : ?>
                            <li><a href="<?php echo esc_url($page['url']); ?>"><?php echo esc_html($page['name']); ?></a></li>
                        <?php endforeach; ?>
                        <?php if (count($finding['pages']) > self::PAGES_SHOWN) : ?>
                            <li>dan <?php echo esc_html((string) (count($finding['pages']) - self::PAGES_SHOWN)); ?> lainnya</li>
                        <?php endif; ?>
                    </ul>
                    <?php if (($finding['action'] ?? '') === 'buka') : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rl_seo">
                            <?php wp_nonce_field('rl_seo'); ?>
                            <button class="button" name="tindakan" value="buka">Buka semua kategori ini</button>
                        </form>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
        <?php
    }

    private static function queries(): void
    {
        $stored = SearchQueries::stored();
        $rows = SearchQueries::opportunities();
        ?>
        <section class="card rl-admin-wide">
            <h2>Kata kunci dari Google</h2>
            <?php if ($stored['at'] === '') : ?>
                <p>Setelah situs online dan terdaftar di Search Console, di sini tampil kata yang diketik orang sebelum menemukan situsmu, dan mana yang paling mudah dinaikkan.</p>
            <?php elseif ($rows === []) : ?>
                <p>Data <?php echo esc_html(Time::show($stored['at'], 'j F Y')); ?> berisi <?php echo esc_html(number_format_i18n(count($stored['rows']))); ?> kata kunci, tetapi belum ada yang berada di posisi 4 sampai 20.</p>
            <?php else : ?>
                <p>Halamanmu sudah muncul untuk kata kunci ini, tinggal dinaikkan. Data <?php echo esc_html(Time::show($stored['at'], 'j F Y')); ?>.</p>
                <table class="widefat striped">
                    <thead><tr><th>Kata kunci</th><th>Posisi rata-rata</th><th>Ditampilkan</th><th>Diklik</th><th>Saran</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row) : ?>
                            <tr>
                                <td><strong><?php echo esc_html($row['query']); ?></strong></td>
                                <td><?php echo esc_html(number_format_i18n($row['position'], 1)); ?></td>
                                <td><?php echo esc_html(number_format_i18n($row['impressions'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($row['clicks'])); ?></td>
                                <td><?php echo $row['position'] <= 10 ? 'Buat judul dan deskripsinya lebih menarik dan jelas.' : 'Tambahkan bagian yang menjawab pencarian ini.'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rl_seo_queries">
                <?php wp_nonce_field('rl_seo_queries'); ?>
                <p><label for="rl-kueri">File ekspor dari Search Console (Performa, Ekspor, Download CSV)</label><br>
                    <input id="rl-kueri" type="file" name="file" accept=".zip,.csv" required>
                    <button class="button">Unggah</button></p>
            </form>
        </section>
        <?php
    }

    /** @param list<array{phrase: string, exam: string, impressions: int}> $topics */
    private static function topics(array $topics): void
    {
        if ($topics === []) {
            return;
        }
        ?>
        <section class="card">
            <h2>Kata kunci untuk materi berikutnya</h2>
            <p>Topik ujian yang belum punya materi di situsmu.</p>
            <ul class="ul-disc">
                <?php foreach ($topics as $topic) : ?>
                    <li><?php echo esc_html($topic['phrase']); ?><?php echo $topic['impressions'] > 0 ? esc_html(', sudah dicari ' . number_format_i18n($topic['impressions']) . ' kali') : ''; ?></li>
                <?php endforeach; ?>
            </ul>
            <p><a class="button" href="<?php echo esc_url(admin_url('post-new.php?post_type=rl_ilmu')); ?>">Tulis materi</a></p>
        </section>
        <?php
    }

    private static function log(): void
    {
        ?>
        <section class="card">
            <h2>Riwayat</h2>
            <table class="widefat striped">
                <thead><tr><th>Waktu</th><th>Catatan</th><th>Dikabarkan</th></tr></thead>
                <tbody>
                    <?php foreach (DailyRun::log() as $entry) : ?>
                        <tr>
                            <td><?php echo esc_html(Time::show($entry['at'], 'j M, H.i')); ?></td>
                            <td><?php echo esc_html((string) $entry['findings']); ?></td>
                            <td><?php echo esc_html($entry['sent'] > 0 ? "{$entry['sent']} halaman. {$entry['note']}" : $entry['note']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    /** Kata kunci tujuan dan halaman yang menjawabnya, supaya terlihat ujian mana yang masih perlu diterbitkan. */
    private static function keywords(): void
    {
        $groups = Keywords::all();
        $links = array_merge(...array_column($groups, 'links'));
        $ready = count(array_filter($links, static fn (array $link): bool => $link['isReady']));
        $hasData = SearchQueries::stored()['rows'] !== [];
        ?>
        <section class="card rl-admin-wide" id="rl-kata-kunci">
            <h2>Peta kata kunci</h2>
            <p><strong><?php echo esc_html("{$ready} dari " . count($links)); ?></strong> kata kunci sudah punya halaman berisi. Beranda hanya menyebut ujian yang soalnya sudah terbit, jadi daftar ini bertambah sendiri setiap kali kamu menerbitkan paket atau materi.</p>
            <p>Judul beranda sekarang: <strong><?php echo esc_html(Keywords::homeTitle() . ' | ' . get_bloginfo('name')); ?></strong></p>
            <table class="widefat striped">
                <thead><tr><th>Ujian</th><th>Kata kunci</th><th>Halaman</th><?php echo $hasData ? '<th>Ditampilkan Google</th>' : ''; ?></tr></thead>
                <tbody>
                    <?php foreach ($groups as $group) : ?>
                        <?php foreach ($group['links'] as $index => $link) : ?>
                            <tr>
                                <td><?php echo $index === 0 ? '<strong>' . esc_html($group['name']) . '</strong><br>' . esc_html($group['packets'] === 0 ? 'Soal belum terbit' : "{$group['packets']} paket terbit") : ''; ?></td>
                                <td><?php echo esc_html($link['phrase']); ?></td>
                                <td><?php echo $link['isReady'] ? sprintf('<a href="%s">Buka halaman</a>', esc_url($link['url'])) : 'Menunggu soal atau materinya terbit'; ?></td>
                                <?php echo $hasData ? '<td>' . esc_html(number_format_i18n(SearchQueries::impressionsFor($link['phrase']))) . '</td>' : ''; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    private static function help(): void
    {
        ?>
        <section class="card rl-admin-wide">
            <h2>Cara memakai</h2>
            <ol>
                <li>Klik <strong>Nyalakan</strong> sekali. Sesudah itu alatnya berjalan sendiri setiap pagi.</li>
                <li>Buka halaman ini atau Dashboard, lalu selesaikan pekerjaan di <strong>Kerjakan hari ini</strong>.</li>
                <li>Seminggu sekali, unduh laporan Performa dari Search Console dan unggah di bagian <strong>Kata kunci dari Google</strong>.</li>
            </ol>
            <p>Google menemukan halaman baru lewat <a href="<?php echo esc_url(home_url('/wp-sitemap.xml')); ?>">peta situs</a> yang dibuat otomatis. Bing dan mesin pencari lain dikabari langsung oleh alat ini. Peringkat tetap ditentukan mesin pencari, dan biasanya baru terlihat setelah beberapa minggu sampai beberapa bulan.</p>
            <?php if (! SiteAudit::isOnline()) : ?>
                <p>Selama situs masih di komputermu, pemeriksaannya berjalan penuh, tetapi tidak ada yang dikirim ke mesin pencari.</p>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function widget(): void
    {
        printf('<p>Alat harian: <strong>%s</strong></p>', DailyRun::isEnabled() ? 'Menyala' : 'Mati');
        self::taskList();
        printf('<p><a class="button button-primary" href="%s">Buka SEO Harian</a></p>', esc_url(Menu::url(self::SLUG)));
    }
}
