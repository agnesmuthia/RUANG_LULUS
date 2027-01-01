<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Account\Mailer;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Growth\ContentPlan;
use RuangLulus\Core\Growth\NewContent;
use RuangLulus\Core\Growth\Newsletter;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Growth\SitePage;
use RuangLulus\Core\Growth\SitePages;
use RuangLulus\Core\Growth\SocialChannel;
use RuangLulus\Core\Growth\Traffic;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookKind;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

/** RUANG LULUS > Tumbuhkan pengunjung: bagikan, kalender 90 hari, dan newsletter. */
final class VisitorsPage
{
    public const string SLUG = 'rl-tumbuh';

    private const array TABS = ['bagikan' => 'Bagikan', 'kalender' => 'Kalender 90 hari', 'newsletter' => 'Newsletter'];
    private const array RANGES = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari', 0 => 'Sejak awal'];

    public static function register(): void
    {
        add_action('admin_post_rl_plan_start', self::startPlan(...));
        add_action('wp_ajax_rl_plan_tick', self::tick(...));
        add_action('admin_post_rl_newsletter', self::newsletter(...));
        add_action('admin_post_rl_newsletter_csv', self::csv(...));
        add_action('admin_enqueue_scripts', static function (string $hook): void {
            if (str_ends_with($hook, '_' . self::SLUG)) {
                wp_enqueue_script('rl-tumbuh', plugins_url('assets/tumbuh.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/tumbuh.js'), ['in_footer' => true]);
                wp_localize_script('rl-tumbuh', 'rlTumbuh', ['nonce' => wp_create_nonce('rl_plan_tick')]);
            }
        });
    }

    public static function render(): void
    {
        $tab = sanitize_key($_GET['tab'] ?? '');
        $tab = isset(self::TABS[$tab]) ? $tab : 'bagikan';
        ?>
        <div class="wrap rl-admin">
            <h1>Tumbuhkan pengunjung</h1>
            <?php $old = Notice::show(); ?>
            <nav class="nav-tab-wrapper">
                <?php foreach (self::TABS as $key => $label) : ?>
                    <a class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url(Menu::url(self::SLUG, ['tab' => $key])); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (! get_option('blog_public')) : ?>
                <div class="notice notice-warning inline"><p>Situs masih disembunyikan dari mesin pencari (<a href="<?php echo esc_url(admin_url('options-reading.php')); ?>">Settings &gt; Reading</a>). Tautan yang kamu bagikan tetap bisa dibuka orang, tetapi Google belum menampilkan situsmu dan pemberitahuan ke mesin pencari belum dikirim.</p></div>
            <?php endif; ?>
            <?php
            match ($tab) {
                'kalender' => self::calendar(),
                'newsletter' => self::mail($old),
                default => self::share(),
            };
            ?>
        </div>
        <?php
    }

    private static function share(): void
    {
        $pages = SitePages::all();
        // Artikel terbaru paling sering dibagikan, jadi menjadi pilihan awal.
        $article = EbookRepository::published(1, ['meta_key' => ArticleWriterPage::KEYWORD]);
        $wanted = (string) wp_unslash($_GET['alamat'] ?? ($article === [] ? '' : $article[0]->url));
        $page = array_find($pages, static fn (SitePage $page): bool => $page->url === $wanted) ?? $pages[0];
        $description = $page->description !== '' ? $page->description : 'Latihan soal dan materi persiapan ujian di RUANG LULUS.';
        $days = isset($_GET['hari']) ? absint($_GET['hari']) : 30;
        $days = isset(self::RANGES[$days]) ? $days : 30;
        $results = Traffic::results($days);
        $most = max(1, ...array_column($results, 'visits'));
        ?>
        <h2>Dari mana pengunjung datang</h2>
        <ul class="rl-rentang" aria-label="Rentang waktu">
            <?php foreach (self::RANGES as $value => $label) : ?>
                <li><a href="<?php echo esc_url(Menu::url(self::SLUG, ['hari' => $value, 'alamat' => rawurlencode($page->url)])); ?>"<?php echo $value === $days ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a></li>
            <?php endforeach; ?>
        </ul>
        <div class="rl-gulir">
            <table class="widefat striped rl-saluran">
                <thead><tr><th>Saluran</th><th>Tautan dibuka</th><th class="num">Orang</th><th class="num">Klik unduh, daftar, atau latihan</th></tr></thead>
                <tbody>
                    <?php foreach (SocialChannel::cases() as $channel) : $row = $results[$channel->value]; ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($channel->label()); ?></th>
                            <td><span class="rl-lajur" style="--p:<?php echo esc_attr((string) round($row->visits / $most * 100)); ?>%"></span> <?php echo esc_html(number_format_i18n($row->visits)); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n($row->visitors)); ?></td>
                            <td class="num"><?php echo esc_html(number_format_i18n($row->clicks)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="description">Hanya tautan dari halaman ini, tombol bagikan di situs, dan newsletter yang terhitung. Satu peramban dihitung satu orang per saluran selama 30 hari. Bot pratinjau tautan tidak ikut terhitung selama tidak menjalankan JavaScript.</p>

        <h2>Bagikan satu halaman</h2>
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="rl-pilih-halaman">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::SLUG); ?>">
            <label for="rl-alamat">Halaman</label>
            <select id="rl-alamat" name="alamat">
                <?php foreach ($pages as $choice) : ?>
                    <option value="<?php echo esc_attr($choice->url); ?>"<?php selected($choice->url, $page->url); ?>><?php echo esc_html($choice->name); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button">Tampilkan teksnya</button>
        </form>
        <div class="rl-admin-grid rl-jarak">
            <?php foreach (SocialChannel::social() as $channel) : ?>
                <?php
                $text = $channel->caption($page->title, $description, $page->url, self::topic($page));
                $share = $channel->shareUrl($text, $channel->tag($page->url));
                $field = "rl-teks-{$channel->value}";
                ?>
                <div class="card">
                    <h3><?php echo esc_html($channel->label()); ?></h3>
                    <label class="screen-reader-text" for="<?php echo esc_attr($field); ?>">Teks untuk <?php echo esc_html($channel->label()); ?></label>
                    <textarea id="<?php echo esc_attr($field); ?>" rows="7" class="large-text"><?php echo esc_textarea($text); ?></textarea>
                    <p class="description"><?php echo esc_html($channel->hint()); ?></p>
                    <p>
                        <button type="button" class="button button-primary" data-salin="<?php echo esc_attr($field); ?>">Salin teks</button>
                        <button type="button" class="button" data-salin-nilai="<?php echo esc_attr($channel->tag($page->url)); ?>">Salin tautan</button>
                        <?php if ($share !== '') : ?><a class="button" data-bagikan="<?php echo esc_attr($field); ?>" href="<?php echo esc_url($share); ?>" target="_blank" rel="noopener">Bagikan</a><?php endif; ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        self::ideas();
        $last = NewContent::last();
        ?>
        <h2>Pemberitahuan ke mesin pencari</h2>
        <p>Setiap artikel atau materi yang terbit dikabarkan otomatis ke Bing dan mesin pencari lain yang memakai IndexNow, sekitar satu menit kemudian. Google tidak memakai cara ini; Google membaca <a href="<?php echo esc_url(home_url('/wp-sitemap.xml')); ?>">peta situs</a> setelah situsmu didaftarkan di Search Console.</p>
        <p><strong>Terakhir:</strong> <?php echo esc_html($last === null ? 'belum ada artikel baru sejak fitur ini dipasang.' : Time::show($last['at'], 'j F Y, H:i') . '. ' . $last['note']); ?></p>
        <?php
    }

    /** Nama ujian untuk tagar, misalnya CPNS, dari kata di judulnya. */
    private static function topic(SitePage $page): string
    {
        return preg_match('/\b(CPNS|PPPK|TKA|UTBK|LPDP|IELTS|OSN|TNI|Polri)\b/i', "{$page->title} {$page->name}", $match) === 1 ? $match[1] : '';
    }

    /** Kata kunci yang belum punya artikel. */
    private static function ideas(): void
    {
        $written = array_map(
            static fn (Ebook $ebook): string => mb_strtolower((string) get_post_meta($ebook->id, ArticleWriterPage::KEYWORD, true)),
            array_filter(EbookRepository::all(), static fn (Ebook $ebook): bool => $ebook->kind === EbookKind::Article),
        );
        $ideas = array_slice(array_values(array_filter(ContentPlan::topics(), static fn (string $phrase): bool => ! in_array(mb_strtolower($phrase), $written, true))), 0, 8);
        ?>
        <h2>Ide artikel berikutnya</h2>
        <p>Kata kunci yang belum punya artikel. Klik untuk langsung menulisnya.</p>
        <p class="rl-ide">
            <?php foreach ($ideas as $phrase) : ?>
                <a class="button" href="<?php echo esc_url(Menu::url(EbooksPage::SLUG, ['tampil' => 'tulis', 'kata' => rawurlencode($phrase)])); ?>"><?php echo esc_html($phrase); ?></a>
            <?php endforeach; ?>
        </p>
        <?php
    }

    private static function calendar(): void
    {
        $plan = ContentPlan::read();

        if ($plan === null) {
            ?>
            <p>Satu artikel setiap minggu, lalu dibagikan ke saluran berbeda setiap harinya. Topiknya diambil dari kata kunci yang halamannya sudah berisi. Hari pertama adalah hari kamu menekan tombol ini.</p>
            <?php self::startForm('Mulai kalender hari ini');

            return;
        }

        $days = ContentPlan::days($plan['start']);
        $today = current_datetime()->format('Y-m-d');
        $done = array_flip($plan['done']);
        $current = array_find($days, static fn (array $day): bool => $day['date']->format('Y-m-d') === $today)['week'] ?? 1;
        ?>
        <p><strong id="rl-maju"><?php echo esc_html((string) count($done)); ?></strong> dari <?php echo esc_html((string) ContentPlan::DAYS); ?> hari selesai. Centang tersimpan sendiri.</p>
        <progress id="rl-batang-maju" max="<?php echo esc_attr((string) ContentPlan::DAYS); ?>" value="<?php echo esc_attr((string) count($done)); ?>"></progress>
        <?php foreach (array_chunk($days, 7) as $index => $week) : ?>
            <details class="rl-pekan"<?php echo $index + 1 === $current ? ' open' : ''; ?>>
                <summary>Minggu <?php echo esc_html((string) ($index + 1)); ?>: <?php echo esc_html($week[0]['topic']); ?></summary>
                <ul>
                    <?php foreach ($week as $day) : ?>
                        <?php $isToday = $day['date']->format('Y-m-d') === $today; ?>
                        <li class="<?php echo $isToday ? 'is-hari-ini' : ''; ?>">
                            <label><input type="checkbox" data-hari="<?php echo esc_attr((string) $day['day']); ?>"<?php checked(isset($done[$day['day']])); ?>>
                                <span><strong><?php echo esc_html(($isToday ? 'Hari ini, ' : '') . Time::show($day['date']->setTimezone(new \DateTimeZone('UTC'))->format(Time::DB_FORMAT), 'l j M')); ?></strong><br><?php echo esc_html($day['task']); ?></span></label>
                            <?php if ($day['isArticle']) : ?><a href="<?php echo esc_url(Menu::url(EbooksPage::SLUG, ['tampil' => 'tulis', 'kata' => rawurlencode($day['topic'])])); ?>">Tulis</a><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endforeach; ?>
        <div class="rl-jarak"><?php self::startForm('Mulai ulang dari hari ini (centang dihapus)'); ?></div>
        <?php
    }

    private static function startForm(string $label): void
    {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="rl_plan_start">
            <?php wp_nonce_field('rl_plan_start'); ?>
            <button class="button<?php echo ContentPlan::read() === null ? ' button-primary' : ''; ?>"><?php echo esc_html($label); ?></button>
        </form>
        <?php
    }

    /** @param array<string, mixed> $old */
    private static function mail(array $old): void
    {
        $counts = Newsletter::counts();
        $job = Newsletter::job();
        $recent = EbookRepository::published(3, ['meta_key' => ArticleWriterPage::KEYWORD]);
        $suggested = $recent === [] ? '' : "Halo,\n\nAda bacaan baru di RUANG LULUS:\n\n"
            . implode("\n\n", array_map(static fn (Ebook $ebook): string => "{$ebook->title}\n" . SocialChannel::Newsletter->tag($ebook->url), $recent));
        ?>
        <dl class="rl-angka">
            <div><dt>Pelanggan aktif</dt><dd><?php echo esc_html(number_format_i18n($counts['active'])); ?></dd></div>
            <div><dt>Menunggu konfirmasi</dt><dd><?php echo esc_html(number_format_i18n($counts['pending'])); ?></dd></div>
        </dl>
        <p>Formulirnya tampil di bawah artikel dan e-book, atau di halaman mana pun dengan shortcode <code>[rl_newsletter]</code>. Hanya untuk usia 18 tahun ke atas, dan alamat baru aktif setelah pemiliknya menekan tombol konfirmasi di email.</p>
        <?php if ($job !== null) : ?>
            <p><strong>Kiriman terakhir "<?php echo esc_html($job['subject']); ?>":</strong>
                <?php echo esc_html("{$job['sent']} terkirim, {$job['failed']} gagal, dari {$job['total']} pelanggan. " . ($job['done'] ? 'Selesai.' : 'Sedang berjalan, ' . Newsletter::BATCH . ' email setiap 5 menit.')); ?></p>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rl-form-soal">
            <input type="hidden" name="action" value="rl_newsletter">
            <?php wp_nonce_field('rl_newsletter'); ?>
            <h2>Tulis kiriman</h2>
            <p><label for="rl-subjek">Judul email</label><input type="text" id="rl-subjek" name="subject" required maxlength="120" value="<?php echo esc_attr((string) ($old['subject'] ?? '')); ?>"></p>
            <p><label for="rl-isi-email">Isi</label><textarea id="rl-isi-email" name="body" rows="12" required><?php echo esc_textarea((string) ($old['body'] ?? $suggested)); ?></textarea>
                <small>Teks biasa. Tautan berhenti berlangganan ditambahkan otomatis.</small></p>
            <p>
                <button class="button" name="task" value="coba">Kirim percobaan ke emailku</button>
                <button class="button button-primary" name="task" value="kirim"<?php disabled($counts['active'] === 0 || ($job !== null && ! $job['done'])); ?>>Kirim ke semua pelanggan</button>
                <?php if ($job !== null && ! $job['done']) : ?><button class="button" name="task" value="henti" formnovalidate>Hentikan kiriman</button><?php endif; ?>
            </p>
        </form>
        <p><a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=rl_newsletter_csv'), 'rl_newsletter_csv')); ?>">Unduh daftar pelanggan (CSV)</a></p>
        <details class="rl-jarak"><summary>Kalimat untuk Kebijakan Privasi</summary>
            <p>Bila kamu berlangganan newsletter, kami menyimpan alamat email dan waktu konfirmasinya sampai kamu berhenti berlangganan. Alamat yang tidak dikonfirmasi dihapus setelah 7 hari. Tautan yang kami bagikan memuat nama salurannya; kami hanya menghitung jumlah kunjungan per saluran dan tidak mencatat siapa pengunjungnya. Perambanmu menyimpan catatan kecil supaya tidak dihitung dua kali.</p>
        </details>
        <?php
    }

    public static function startPlan(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_plan_start');
        ContentPlan::start();
        self::go('kalender');
    }

    public static function tick(): void
    {
        check_ajax_referer('rl_plan_tick');

        if (! Capability::ManageSettings->allowed()) {
            wp_send_json_error(null, 403);
        }

        ContentPlan::tick(absint($_POST['hari'] ?? 0), ($_POST['selesai'] ?? '') === '1');
        wp_send_json_success(['jumlah' => count(ContentPlan::read()['done'] ?? [])]);
    }

    public static function newsletter(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_newsletter');

        $task = sanitize_key($_POST['task'] ?? '');
        $subject = trim(sanitize_text_field(wp_unslash($_POST['subject'] ?? '')));
        $body = trim(sanitize_textarea_field(wp_unslash($_POST['body'] ?? '')));

        if ($task === 'henti') {
            Newsletter::cancel();
            Notice::flash('Kiriman dihentikan. Yang sudah terkirim tidak bisa ditarik.');
        } elseif ($subject === '' || $body === '') {
            Notice::flash('Isi judul dan isi emailnya.', true, [], compact('subject', 'body'));
        } elseif ($task === 'coba') {
            $email = wp_get_current_user()->user_email;
            $isSent = Mailer::newsletter($email, "[Percobaan] {$subject}", $body, home_url('/'));
            Notice::flash($isSent ? "Percobaan dikirim ke {$email}." : 'Email tidak bisa dikirim. Periksa pengaturan SMTP.', ! $isSent, [], compact('subject', 'body'));
        } elseif (Newsletter::queue($subject, $body)) {
            AuditLog::record('newsletter_queued', detail: mb_substr($subject, 0, 100));
            Notice::flash('Kiriman masuk antrean dan dikirim bertahap.');
        } else {
            Notice::flash('Kiriman sebelumnya belum selesai.', true, [], compact('subject', 'body'));
        }

        self::go('newsletter');
    }

    public static function csv(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_newsletter_csv');
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="pelanggan-newsletter.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['email', 'dikonfirmasi (UTC)'], escape: '');

        foreach (Newsletter::active() as $row) {
            // Alamat yang diawali tanda rumus tidak boleh dijalankan oleh aplikasi lembar kerja.
            fputcsv($out, [preg_match('/^[=+\-@]/', $row->email) === 1 ? "'{$row->email}" : $row->email, $row->confirmed_at], escape: '');
        }

        exit;
    }

    private static function go(string $tab): never
    {
        wp_safe_redirect(Menu::url(self::SLUG, ['tab' => $tab]));
        exit;
    }
}
