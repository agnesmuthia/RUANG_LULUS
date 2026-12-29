<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use DateTimeImmutable;
use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Marketing\CampaignResult;
use RuangLulus\Core\Marketing\Campaigns;
use RuangLulus\Core\Marketing\Channel;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Support\AuditLog;

/** Halaman RUANG LULUS > Hasil Iklan: iklan mana yang benar-benar menghasilkan uang. */
final class CampaignsPage
{
    public const string SLUG = 'rl-hasil-iklan';

    private const array RANGES = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari', 0 => 'Sejak awal'];

    public static function register(): void
    {
        add_action('admin_post_rl_campaign', self::create(...));
        add_action('admin_post_rl_campaign_spend', self::spend(...));
        add_action('admin_post_rl_campaign_delete', self::delete(...));
    }

    public static function render(): void
    {
        $days = isset($_GET['hari']) ? absint($_GET['hari']) : 30;
        $days = isset(self::RANGES[$days]) ? $days : 30;
        $campaigns = Campaigns::all();
        $results = Campaigns::results($days);
        $fromAds = array_diff_key($results, [0 => true]);
        ?>
        <div class="wrap rl-admin">
            <h1>Hasil Iklan</h1>
            <?php $old = Notice::show(); ?>
            <p>Lihat iklan mana yang benar-benar menghasilkan uang, bukan hanya mendatangkan pengunjung.</p>
            <?php if ($campaigns !== []) : ?>
                <ul class="rl-rentang" aria-label="Rentang waktu">
                    <?php foreach (self::RANGES as $value => $label) : ?>
                        <li><a href="<?php echo esc_url(Menu::url(self::SLUG, ['hari' => $value])); ?>"<?php echo $value === $days ? ' aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php
                self::summary(CampaignResult::total(array_values($fromAds)));
                self::table($campaigns, $results);
                ?>
            <?php endif; ?>
            <div class="rl-admin-grid is-dua rl-jarak">
                <?php
                self::createForm($old);

                if ($campaigns !== []) {
                    self::spendForm($campaigns, $old);
                }

                self::help();
                ?>
            </div>
        </div>
        <?php
    }

    /** Rupiah dengan tanda minus di depan. */
    public static function money(int $amount): string
    {
        return ($amount < 0 ? '−' : '') . Plan::rupiah(abs($amount));
    }

    private static function number(float $value, int $decimals = 0): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private static function percent(?float $value): string
    {
        return $value === null ? 'Belum bisa dihitung' : ($value < 0 ? '−' : '') . self::number(abs($value)) . '%';
    }

    private static function summary(CampaignResult $total): void
    {
        $tiles = [
            'Laba setelah biaya iklan' => self::money($total->profit()),
            'Uang masuk dari iklan' => self::money($total->revenue),
            'Biaya iklan' => self::money($total->spend),
            'ROI' => self::percent($total->roi()),
        ];
        ?>
        <dl class="rl-angka">
            <?php foreach ($tiles as $label => $value) : ?>
                <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($value); ?></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php
    }

    /**
     * @param list<object> $campaigns
     * @param array<int, CampaignResult> $results
     */
    private static function table(array $campaigns, array $results): void
    {
        // Yang paling banyak labanya di atas.
        usort($campaigns, static fn (object $a, object $b): int => $results[(int) $b->id]->profit() <=> $results[(int) $a->id]->profit());
        $largest = max(1, ...array_map(static fn (object $campaign): int => abs($results[(int) $campaign->id]->profit()), $campaigns));
        $organic = $results[0];
        ?>
        <div class="rl-gulir">
            <table class="widefat striped rl-hasil-iklan">
                <thead><tr><th>Iklan</th><th>Laba setelah biaya iklan</th><th class="num">Biaya</th><th class="num">Pengunjung</th><th class="num">Mendaftar</th><th class="num">Pembeli</th><th class="num">Uang masuk</th><th class="num">ROI</th><th>Kesimpulan</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($campaigns as $campaign) : ?>
                        <?php
                        $result = $results[(int) $campaign->id];
                        $verdict = $result->verdict();
                        $profit = $result->profit();
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($campaign->name); ?></strong><br>
                                <small><?php echo esc_html((Channel::tryFrom($campaign->channel) ?? Channel::Other)->label()); ?></small>
                                <details><summary>Tautan iklan</summary>
                                    <input type="text" readonly onfocus="this.select()" aria-label="<?php echo esc_attr("Tautan iklan {$campaign->name}"); ?>" value="<?php echo esc_url(Campaigns::link($campaign)); ?>"></details>
                            </td>
                            <td>
                                <span class="rl-batang<?php echo $profit < 0 ? ' is-rugi' : ''; ?>" style="--p:<?php echo esc_attr((string) round(abs($profit) / $largest * 50, 2)); ?>%" aria-hidden="true"></span>
                                <?php echo esc_html(self::money($profit)); ?>
                            </td>
                            <td class="num"><?php echo esc_html(self::money($result->spend)); ?></td>
                            <td class="num"><?php echo esc_html(self::number($result->visits)); ?><?php echo $result->costPerVisit() === null ? '' : '<br><small>' . esc_html(Plan::rupiah((int) round($result->costPerVisit()))) . ' per orang</small>'; ?></td>
                            <td class="num"><?php echo esc_html(self::number($result->signups)); ?></td>
                            <td class="num"><?php echo esc_html(self::number($result->orders)); ?><?php echo $result->costPerOrder() === null ? '' : '<br><small>' . esc_html(Plan::rupiah((int) round($result->costPerOrder()))) . ' per pembeli</small>'; ?></td>
                            <td class="num"><?php echo esc_html(self::money($result->revenue)); ?></td>
                            <td class="num"><?php echo esc_html($result->roi() === null ? '–' : self::percent($result->roi())); ?></td>
                            <td><span class="rl-simpulan is-<?php echo esc_attr($verdict->tone()); ?>"><span class="dashicons dashicons-<?php echo esc_attr($verdict->icon()); ?>" aria-hidden="true"></span><?php echo esc_html($verdict->label()); ?></span><br><small><?php echo esc_html($verdict->advice()); ?></small></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="rl_campaign_delete">
                                    <input type="hidden" name="id" value="<?php echo esc_attr($campaign->id); ?>">
                                    <?php wp_nonce_field('rl_campaign_delete'); ?>
                                    <button class="button-link button-link-delete" aria-label="<?php echo esc_attr("Hapus {$campaign->name}"); ?>">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p>Pembelian yang tidak berasal dari iklan pada waktu yang sama: <strong><?php echo esc_html(self::number($organic->orders)); ?></strong> pembeli, <strong><?php echo esc_html(self::money($organic->revenue)); ?></strong>.</p>
        <?php
    }

    /** @param array<string, mixed> $old */
    private static function createForm(array $old): void
    {
        $targets = self::landings();
        ?>
        <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <h2>Buat tautan iklan</h2>
            <input type="hidden" name="action" value="rl_campaign">
            <?php wp_nonce_field('rl_campaign'); ?>
            <p><label for="rl-nama">Nama iklan</label><br>
                <input type="text" class="regular-text" id="rl-nama" name="nama" required maxlength="80" placeholder="Video CPNS Januari" value="<?php echo esc_attr((string) ($old['nama'] ?? '')); ?>"></p>
            <p><label for="rl-tempat">Dipasang di</label><br>
                <select id="rl-tempat" name="tempat">
                    <?php foreach (Channel::cases() as $channel) : ?>
                        <option value="<?php echo esc_attr($channel->value); ?>"<?php selected($old['tempat'] ?? '', $channel->value); ?>><?php echo esc_html($channel->label()); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <p><label for="rl-tujuan">Halaman yang dibuka setelah iklan diklik</label><br>
                <select id="rl-tujuan" name="tujuan">
                    <?php foreach ($targets as $key => $target) : ?>
                        <option value="<?php echo esc_attr($key); ?>"<?php selected($old['tujuan'] ?? '', $key); ?>><?php echo esc_html($target['name']); ?></option>
                    <?php endforeach; ?>
                </select><br>
                <small>Pilih halaman yang isinya sama dengan yang dijanjikan iklanmu.</small></p>
            <button class="button button-primary">Buat tautan</button>
        </form>
        <?php
    }

    /**
     * @param list<object> $campaigns
     * @param array<string, mixed> $old
     */
    private static function spendForm(array $campaigns, array $old): void
    {
        $today = current_datetime()->format('Y-m-d');
        $log = Campaigns::spendLog();
        ?>
        <section class="card">
            <h2>Catat biaya iklan</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rl_campaign_spend">
                <?php wp_nonce_field('rl_campaign_spend'); ?>
                <p><label for="rl-iklan-biaya">Iklan</label><br>
                    <select id="rl-iklan-biaya" name="id">
                        <?php foreach ($campaigns as $campaign) : ?>
                            <option value="<?php echo esc_attr($campaign->id); ?>"<?php selected($old['id'] ?? '', $campaign->id); ?>><?php echo esc_html($campaign->name); ?></option>
                        <?php endforeach; ?>
                    </select></p>
                <p><label for="rl-tanggal">Tanggal</label><br>
                    <input type="date" id="rl-tanggal" name="tanggal" required max="<?php echo esc_attr($today); ?>" value="<?php echo esc_attr((string) ($old['tanggal'] ?? $today)); ?>"></p>
                <p><label for="rl-biaya">Biaya hari itu (Rp)</label><br>
                    <input type="text" id="rl-biaya" name="biaya" inputmode="numeric" required placeholder="50.000" value="<?php echo esc_attr((string) ($old['biaya'] ?? '')); ?>"><br>
                    <small>Angkanya ada di Google Ads atau Meta Ads. Mengisi tanggal yang sama lagi akan menggantikan angka lamanya. Isi 0 untuk mengosongkan.</small></p>
                <button class="button button-primary">Simpan biaya</button>
            </form>
            <?php if ($log !== []) : ?>
                <h3>Catatan terakhir</h3>
                <table class="widefat striped">
                    <thead><tr><th>Tanggal</th><th>Iklan</th><th class="num">Biaya</th></tr></thead>
                    <tbody>
                        <?php foreach ($log as $row) : ?>
                            <tr><td><?php echo esc_html(new DateTimeImmutable($row->day)->format('d/m/Y')); ?></td><td><?php echo esc_html($row->name); ?></td><td class="num"><?php echo esc_html(self::money((int) $row->spend)); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function help(): void
    {
        ?>
        <section class="card rl-admin-wide">
            <h2>Cara memakai</h2>
            <ol>
                <li>Buat satu tautan untuk setiap iklan, lalu tempel tautan itu sebagai alamat tujuan di Google Ads, Meta Ads, atau TikTok Ads. Jangan memakai satu tautan untuk dua iklan.</li>
                <li>Catat biayanya setiap hari atau seminggu sekali.</li>
                <li>Baca kolom <strong>Kesimpulan</strong>. Tambah anggaran iklan yang menghasilkan, kecilkan yang rugi.</li>
            </ol>
            <p>Sebelum memasang iklan, hitung dulu perkiraannya di <a href="<?php echo esc_url(Menu::url(BusinessPage::SLUG)); ?>">Simulasi Bisnis</a>.</p>
            <h3>Yang perlu diketahui</h3>
            <ul class="ul-disc">
                <li>Pembelian dihitung milik iklan bila terjadi paling lama <?php echo (int) Attribution::WINDOW_DAYS; ?> hari setelah iklannya diklik dan pembayarannya sudah kamu terima.</li>
                <li>Orang yang mengklik di HP lalu membeli di laptop bisa tidak tercatat, jadi hasil sebenarnya bisa sedikit lebih tinggi.</li>
                <li>Laba di sini hanya uang masuk dikurangi biaya iklan. Hosting dan biaya lain dihitung di Simulasi Bisnis.</li>
                <li>Iklan berbayar tidak menaikkan peringkat di hasil pencarian biasa.</li>
            </ul>
            <details><summary><strong>Teks untuk Kebijakan Privasi</strong></summary>
                <p>Tambahkan ke halaman Kebijakan Privasi lewat blok <strong>Custom HTML</strong> sebelum iklan pertamamu berjalan.</p>
                <textarea class="large-text code" rows="5" readonly aria-label="Teks kebijakan pengukuran iklan"><?php echo esc_textarea((string) file_get_contents(RL_CORE_DIR . '/data/kebijakan-ukur-iklan.html')); ?></textarea></details>
        </section>
        <?php
    }

    /** @return array<string, array{name: string, url: string}> Halaman publik yang masuk akal menjadi tujuan iklan. */
    private static function landings(): array
    {
        $targets = [
            'beranda' => ['name' => 'Beranda', 'url' => home_url('/')],
            'simulasi' => ['name' => 'Semua simulasi', 'url' => Pages::url('simulasi')],
            'daftar' => ['name' => 'Daftar akun', 'url' => Pages::url('daftar')],
        ];

        foreach (Catalog::exams() as $exam) {
            if ($exam->status === CategoryStatus::Open) {
                $targets["ujian-{$exam->id}"] = ['name' => $exam->name, 'url' => $exam->url];
            }
        }

        return $targets;
    }

    /** @return array<string, string> */
    private static function input(): array
    {
        return array_map(static fn (mixed $value): string => is_string($value) ? sanitize_text_field($value) : '', wp_unslash($_POST));
    }

    private static function create(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_campaign');

        $input = self::input();
        $name = mb_substr($input['nama'] ?? '', 0, 80);
        $target = self::landings()[$input['tujuan'] ?? ''] ?? null;

        if ($name === '' || $target === null) {
            Notice::flash('Tautan belum dibuat.', true, ['Isi nama iklan dan pilih halaman tujuannya.'], $input);
        } else {
            $campaign = Campaigns::create($name, Channel::tryFrom($input['tempat'] ?? '') ?? Channel::Other, $target['url']);
            AuditLog::record('campaign_created', 'campaign', (int) $campaign->id, $campaign->code);
            Notice::flash('Tautan sudah dibuat. Salin lalu tempel di iklanmu:', details: [Campaigns::link($campaign)]);
        }

        self::back();
    }

    private static function spend(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_campaign_spend');

        $input = self::input();
        $campaign = Campaigns::find(absint($input['id'] ?? 0));
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $input['tanggal'] ?? '', wp_timezone());
        $amount = PlansPage::amount($input['biaya'] ?? '');

        if ($campaign === null || $day === false || $day->format('Y-m-d') !== $input['tanggal'] || $day > current_datetime() || $amount === null) {
            Notice::flash('Biaya belum disimpan.', true, ['Pilih iklannya, tanggal yang sudah lewat, dan jumlah dalam rupiah tanpa koma.'], $input);
        } else {
            Campaigns::saveSpend((int) $campaign->id, $input['tanggal'], $amount);
            Notice::flash("Biaya {$campaign->name} tanggal {$day->format('d/m/Y')} disimpan: " . Plan::rupiah($amount) . '.');
        }

        self::back();
    }

    private static function delete(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_campaign_delete');

        $campaign = Campaigns::find(absint($_POST['id'] ?? 0));

        if ($campaign !== null && Campaigns::delete((int) $campaign->id)) {
            AuditLog::record('campaign_deleted', 'campaign', (int) $campaign->id, $campaign->code);
            Notice::flash("Iklan {$campaign->name} dihapus.");
        } elseif ($campaign !== null) {
            Notice::flash("Iklan {$campaign->name} sudah punya pesanan, jadi catatannya disimpan.", isError: true);
        }

        self::back();
    }

    private static function back(): never
    {
        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }
}
