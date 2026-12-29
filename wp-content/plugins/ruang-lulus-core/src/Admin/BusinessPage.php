<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Marketing\CampaignResult;
use RuangLulus\Core\Marketing\Campaigns;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;

/** Halaman RUANG LULUS > Simulasi Bisnis. Semua hitungannya berjalan di peramban, tidak ada yang disimpan ke situs. */
final class BusinessPage
{
    public const string SLUG = 'rl-bisnis';

    private const int REAL_DAYS = 30;

    public static function register(): void
    {
        add_action('admin_enqueue_scripts', static function (string $hook): void {
            if (str_ends_with($hook, '_' . self::SLUG)) {
                wp_enqueue_script_module('rl-bisnis', plugins_url('assets/bisnis.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/bisnis.js'));
            }
        });
    }

    public static function render(): void
    {
        $plans = array_values(array_filter(PlanRepository::all(), static fn (Plan $plan): bool => $plan->isActive));
        $real = CampaignResult::total(array_values(array_diff_key(Campaigns::results(self::REAL_DAYS), [0 => true])));
        // Nama isian, label, satuan, nilai awal, batas geser, langkah, penjelasan.
        $fields = [
            ['anggaran', 'Anggaran iklan per bulan', 'Rp', 500_000, 5_000_000, 50_000, ''],
            ['cpc', 'Biaya per klik (CPC)', 'Rp', 1_000, 5_000, 50, 'Lihat angkanya di Google Ads atau Meta Ads.'],
            ['persen', 'Pengunjung yang membeli', '%', 2, 10, 0.1, 'Dari 100 orang yang mengklik, berapa yang membeli.'],
            ['harga', 'Harga paket', 'Rp', $plans === [] ? 35_000 : $plans[0]->due(), 200_000, 1_000, ''],
            ['lain', 'Biaya lain per bulan', 'Rp', 0, 1_000_000, 10_000, 'Hosting, domain, dan alat lain. Bila bayar tahunan, bagi 12.'],
            ['potongan', 'Potongan pembayaran', '%', 0.7, 5, 0.1, 'QRIS Midtrans umumnya 0,7% per transaksi. Isi 0 untuk transfer yang kamu periksa sendiri.'],
        ];
        ?>
        <div class="wrap rl-admin">
            <h1>Simulasi Bisnis</h1>
            <p>Geser angkanya, hasilnya langsung berubah. Angka awalnya hanya contoh, jadi ganti dengan angkamu sendiri.</p>
            <noscript><p>Halaman ini membutuhkan JavaScript.</p></noscript>
            <div class="rl-bisnis" data-rl-bisnis>
                <form class="card" autocomplete="off">
                    <h2>Rencanamu</h2>
                    <?php foreach ($fields as [$name, $label, $unit, $value, $max, $step, $help]) : ?>
                        <div class="rl-geser">
                            <label for="<?php echo esc_attr("rl-{$name}"); ?>"><?php echo esc_html($label); ?></label>
                            <span class="rl-satuan"><?php echo $unit === 'Rp' ? 'Rp' : ''; ?><input type="number" id="<?php echo esc_attr("rl-{$name}"); ?>" name="<?php echo esc_attr($name); ?>" min="0" max="<?php echo $unit === '%' ? 100 : 1_000_000_000; ?>" step="any" value="<?php echo esc_attr((string) $value); ?>"><?php echo $unit === '%' ? '%' : ''; ?></span>
                            <input type="range" data-untuk="<?php echo esc_attr($name); ?>" min="0" max="<?php echo esc_attr((string) $max); ?>" step="<?php echo esc_attr((string) $step); ?>" value="<?php echo esc_attr((string) $value); ?>" aria-label="<?php echo esc_attr("Geser {$label}"); ?>">
                            <?php if ($name === 'harga' && $plans !== []) : ?>
                                <span class="rl-pilih-harga">
                                    <?php foreach ($plans as $plan) : ?>
                                        <button type="button" class="button button-small" data-harga="<?php echo esc_attr((string) $plan->due()); ?>"><?php echo esc_html("{$plan->tier->label()} {$plan->duration()}"); ?></button>
                                    <?php endforeach; ?>
                                </span>
                            <?php elseif ($help !== '') : ?>
                                <small><?php echo esc_html($help); ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <p>
                        <button type="reset" class="button">Kembalikan angka awal</button>
                        <?php if ($real->spend > 0 && $real->visits > 0) : ?>
                            <button type="button" class="button" data-nyata="<?php echo esc_attr((string) wp_json_encode([
                                'anggaran' => $real->spend,
                                'cpc' => (int) round($real->costPerVisit()),
                                'persen' => round($real->orders / $real->visits * 100, 2),
                                ...($real->orders > 0 ? ['harga' => (int) round($real->revenue / $real->orders)] : []),
                            ])); ?>">Pakai hasil iklan <?php echo (int) self::REAL_DAYS; ?> hari terakhir</button>
                        <?php endif; ?>
                    </p>
                </form>
                <div>
                    <section class="card" aria-labelledby="rl-judul-hasil">
                        <h2 id="rl-judul-hasil">Perkiraan hasil sebulan</h2>
                        <div aria-live="polite">
                            <p class="rl-utama"><span>Laba bersih</span><strong data-hasil="laba"></strong></p>
                            <p class="rl-saran" data-hasil="saran"></p>
                        </div>
                        <dl class="rl-angka">
                            <?php foreach (['omzet' => 'Omzet', 'roi' => 'ROI', 'klik' => 'Klik', 'pembeli' => 'Pembeli', 'biayaPembeli' => 'Biaya iklan per pembeli', 'impas' => 'Pembeli supaya balik modal'] as $key => $label) : ?>
                                <div><dt><?php echo esc_html($label); ?></dt><dd data-hasil="<?php echo esc_attr($key); ?>"></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                    <section class="card">
                        <h2>Laba bersih menurut jumlah pembeli</h2>
                        <p>Garis putus-putus adalah titik balik modal. Di sebelah kirinya rugi, di sebelah kanannya untung.</p>
                        <div class="rl-grafik" data-grafik></div>
                        <details><summary>Lihat sebagai tabel</summary>
                            <table class="widefat striped"><thead><tr><th class="num">Yang membeli</th><th class="num">Pembeli</th><th class="num">Omzet</th><th class="num">Laba bersih</th><th class="num">ROI</th></tr></thead><tbody data-tabel></tbody></table></details>
                    </section>
                    <section class="card">
                        <h2>Cara menghitungnya</h2>
                        <ul class="ul-disc">
                            <li>Klik = anggaran iklan ÷ biaya per klik</li>
                            <li>Pembeli = klik × persentase pembeli, dibulatkan ke bawah</li>
                            <li>Omzet = pembeli × harga paket</li>
                            <li>Laba bersih = omzet − potongan pembayaran − anggaran iklan − biaya lain</li>
                            <li>ROI = laba bersih ÷ (anggaran iklan + biaya lain)</li>
                        </ul>
                        <p>Ini perkiraan, bukan jaminan. Pajak dan waktu kerjamu belum dihitung. Hasil sebenarnya ada di <a href="<?php echo esc_url(Menu::url(CampaignsPage::SLUG)); ?>">Hasil Iklan</a>.</p>
                    </section>
                </div>
            </div>
        </div>
        <?php
    }
}
