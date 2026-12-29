<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Ads\AdSettings;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Growth\SiteAudit;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Support\AuditLog;

/** Halaman RUANG LULUS > Iklan. */
final class AdsPage
{
    public const string SLUG = 'rl-iklan';

    public static function register(): void
    {
        add_action('admin_post_rl_ads', self::save(...));
    }

    public static function render(): void
    {
        $settings = AdSettings::all();
        ?>
        <div class="wrap rl-admin">
            <h1>Iklan AdSense</h1>
            <?php Notice::show(); ?>
            <p>Halaman ini untuk iklan orang lain yang tampil di situsmu. Untuk iklan yang kamu pasang di Google, Instagram, atau TikTok, buka <a href="<?php echo esc_url(Menu::url(CampaignsPage::SLUG)); ?>">Hasil Iklan</a>.</p>
            <div class="rl-admin-grid is-dua">
                <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <h2>Google AdSense</h2>
                    <p class="rl-number"><?php echo AdSettings::isOn() ? 'Menyala' : 'Mati'; ?></p>
                    <input type="hidden" name="action" value="rl_ads">
                    <?php wp_nonce_field('rl_ads'); ?>
                    <p><label for="rl-client">Nomor penayang</label><br>
                        <input class="regular-text" id="rl-client" name="iklan[client]" value="<?php echo esc_attr($settings['client']); ?>" placeholder="ca-pub-0000000000000000"><br>
                        <small>Di AdSense: Akun, Informasi akun. Isi ini lebih dulu saat mendaftarkan situs.</small></p>
                    <p><label for="rl-slot">Nomor unit iklan</label><br>
                        <input class="regular-text" id="rl-slot" name="iklan[slot]" value="<?php echo esc_attr($settings['slot']); ?>" placeholder="0000000000"><br>
                        <small>Di AdSense: Iklan, Menurut unit iklan, Iklan display. Boleh menempel seluruh kodenya.</small></p>
                    <p><label><input type="checkbox" name="iklan[enabled]" value="1" <?php checked($settings['enabled'], 1); ?>> Tampilkan iklan</label></p>
                    <p><label><input type="checkbox" name="iklan[preview]" value="1" <?php checked($settings['preview'], 1); ?>> Tunjukkan letak iklan kepada tim saja</label><br>
                        <small>Untuk mencoba tanpa akun AdSense. Buka satu materi untuk melihat kotaknya.</small></p>
                    <button class="button button-primary">Simpan</button>
                </form>
                <section class="card">
                    <h2>Siapa yang melihat iklan</h2>
                    <ul class="ul-disc">
                        <li><strong>Pengunjung dan akun gratis:</strong> paling banyak satu iklan per halaman, di bawah isi materi.</li>
                        <li><strong>Premium dan Pro:</strong> bebas iklan.</li>
                        <li><strong>Member di bawah 18 tahun:</strong> bebas iklan.</li>
                        <li><strong>Halaman OSN SD dan TKA SD:</strong> tanpa iklan. Halaman SMP dan SMA memakai penanda usia dari Google.</li>
                        <li><strong>Beranda, simulasi, ujian, hasil, dan halaman akun:</strong> tanpa iklan.</li>
                    </ul>
                    <p>Iklannya tidak dipersonalisasi. Ini lebih aman untuk pembaca yang masih sekolah, tetapi penghasilan per tayangan bisa lebih rendah.</p>
                    <p>Di AdSense, biarkan <strong>Iklan otomatis</strong> mati. Bila dinyalakan, Google bisa menambah iklan di tempat lain. Jangan mengklik iklan di situs sendiri.</p>
                </section>
                <?php self::readiness(); ?>
                <section class="card rl-admin-wide">
                    <h2>Teks untuk Kebijakan Privasi</h2>
                    <p>AdSense mewajibkan penjelasan ini. Sebelum iklan dinyalakan, salin ke halaman Kebijakan Privasi lewat blok <strong>Custom HTML</strong>.</p>
                    <textarea class="large-text code" rows="8" readonly aria-label="Teks kebijakan iklan"><?php echo esc_textarea((string) file_get_contents(RL_CORE_DIR . '/data/kebijakan-iklan.html')); ?></textarea>
                </section>
            </div>
        </div>
        <?php
    }

    public static function save(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_ads');

        $input = (array) wp_unslash($_POST['iklan'] ?? []);
        AdSettings::save($input);
        $saved = AdSettings::all();
        $isRefused = ! empty($input['enabled']) && ! $saved['enabled'];
        AuditLog::record('ads_saved', detail: AdSettings::isOn() ? 'menyala' : 'mati');

        $errors = array_filter([
            trim((string) ($input['client'] ?? '')) !== '' && $saved['client'] === '' ? 'Nomor penayang tidak dikenali. Contohnya ca-pub- diikuti 16 angka.' : '',
            trim((string) ($input['slot'] ?? '')) !== '' && $saved['slot'] === '' ? 'Nomor unit iklan tidak dikenali. Contohnya 10 angka dari data-ad-slot.' : '',
            $isRefused ? 'Iklan belum dinyalakan karena nomor penayang dan nomor unitnya harus terisi.' : '',
        ]);
        Notice::flash($errors === [] ? 'Pengaturan iklan disimpan.' : 'Ada isian yang perlu diperbaiki.', $errors !== [], array_values($errors));
        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    private static function readiness(): void
    {
        $privacy = get_post((int) get_option('wp_page_for_privacy_policy'));
        $isPublished = static fn (int $id): bool => $id > 0 && get_post_status($id) === 'publish';
        $lessons = (int) wp_count_posts(Article::NAME)->publish;
        $items = [
            ['Situs online dengan domain sendiri dan HTTPS', SiteAudit::isOnline() && wp_is_using_https(), 'AdSense tidak menerima situs yang masih di komputer.'],
            ['Kebijakan Privasi terbit dan menjelaskan iklan', get_privacy_policy_url() !== '' && str_contains((string) $privacy?->post_content, 'AdSense'), 'Pakai teks di bawah ini.'],
            ['Halaman Tentang Kami dan Hubungi kami terbit', $isPublished(Pages::id('tentang')) && $isPublished(Pages::id('kontak')), 'Terbitkan keduanya di menu Pages.'],
            ["Materi terbit: {$lessons}", $lessons >= 20, 'Google tidak menyebut jumlah minimal, tetapi menolak situs yang isinya sedikit atau tidak asli. Saran kami 20 materi atau lebih.'],
            ['Nomor penayang terisi', AdSettings::all()['client'] !== '', 'Setelah diisi, tanda pemilik situs dan file ads.txt dibuat otomatis.'],
        ];
        ?>
        <section class="card rl-admin-wide">
            <h2>Sebelum mendaftar AdSense</h2>
            <ul class="rl-checklist">
                <?php foreach ($items as [$label, $isDone, $help]) : ?>
                    <li class="<?php echo $isDone ? 'is-done' : ''; ?>">
                        <span class="dashicons dashicons-<?php echo $isDone ? 'yes-alt' : 'marker'; ?>" aria-hidden="true"></span>
                        <div>
                            <strong><?php echo esc_html($label); ?></strong>
                            <span class="screen-reader-text"><?php echo $isDone ? 'Selesai' : 'Belum selesai'; ?></span>
                            <?php echo $isDone ? '' : '<p>' . esc_html($help) . '</p>'; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
    }
}
