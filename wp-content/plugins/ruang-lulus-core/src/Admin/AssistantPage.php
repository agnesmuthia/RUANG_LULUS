<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Assistant\AssistantSettings;
use RuangLulus\Core\Assistant\AssistantTask;
use RuangLulus\Core\Assistant\ModelGateway;
use RuangLulus\Core\Assistant\UsageLog;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/** Menyalakan asisten belajar, membatasi biayanya, dan melihat pemakaiannya. */
final class AssistantPage
{
    public const string SLUG = 'rl-asisten';

    /** Harga Claude per satu juta token masuk dan keluar, dalam dolar, dicatat Desember 2026. Hanya untuk perbandingan. */
    private const array KNOWN_PRICES = [
        'claude-opus-5-6' => ['Paling teliti', 4.0, 20.0],
        'claude-sonnet-5-6' => ['Menengah', 2.0, 10.0],
        'claude-haiku-5-5' => ['Paling murah', 0.1, 0.5],
    ];

    /** Perkiraan satu jawaban biasa: soal, pembahasan, dan petunjuk masuk, lalu sekitar 200 kata keluar beserta proses berpikirnya. */
    private const int USUAL_INPUT = 1500;
    private const int USUAL_OUTPUT = 900;

    public static function register(): void
    {
        add_action('admin_post_rl_asisten', self::save(...));
        add_action('admin_post_rl_asisten_uji', self::test(...));
        add_action('admin_post_rl_asisten_bersih', self::forget(...));
    }

    public static function render(): void
    {
        $settings = AssistantSettings::all();
        $providers = AssistantSettings::providers();
        $missing = AssistantSettings::missing();
        $error = (array) get_option('rl_assistant_error', []);
        ?>
        <div class="wrap rl-admin">
            <h1>Asisten AI</h1>
            <?php Notice::show(); ?>
            <div class="rl-admin-grid is-dua">
                <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <h2>Asisten belajar untuk Pro</h2>
                    <p class="rl-number"><?php echo AssistantSettings::isOn() ? 'Menyala' : 'Mati'; ?></p>
                    <input type="hidden" name="action" value="rl_asisten">
                    <?php wp_nonce_field('rl_asisten'); ?>
                    <p><label for="rl-penyedia">Penyedia AI</label><br>
                        <select id="rl-penyedia" name="asisten[provider]">
                            <?php foreach ($providers + [$settings['provider'] => ucfirst($settings['provider']) . ' (belum terpasang)'] as $id => $name) : ?>
                                <option value="<?php echo esc_attr($id); ?>" <?php selected($settings['provider'], $id); ?>><?php echo esc_html($name); ?></option>
                            <?php endforeach; ?>
                        </select></p>
                    <p><label for="rl-model">Nama model</label><br>
                        <input class="regular-text" id="rl-model" name="asisten[model]" value="<?php echo esc_attr($settings['model']); ?>"></p>
                    <?php self::number('price_in', 'Harga masuk per 1 juta token (dolar)', $settings['price_in'], 'Salin dari halaman harga penyedianya.'); ?>
                    <?php self::number('price_out', 'Harga keluar per 1 juta token (dolar)', $settings['price_out'], 'Dipakai untuk menghitung biaya. Perbarui bila harganya berubah.'); ?>
                    <?php self::number('monthly_usd', 'Batas biaya per bulan (dolar)', $settings['monthly_usd'], 'Asisten berhenti sendiri sebelum batas ini terlewati.'); ?>
                    <?php self::number('daily', 'Pertanyaan per member per hari', $settings['daily'], '', 1, 100, 1); ?>
                    <?php self::number('min_age', 'Usia minimal', $settings['min_age'], 'Bawaannya 18. Sebelum menurunkannya, baca syarat penyedia untuk pengguna di bawah 18 tahun.', Settings::LOWEST_MIN_AGE, Settings::ADULT_AGE, 1); ?>
                    <p><label><input type="checkbox" name="asisten[enabled]" value="1" <?php checked($settings['enabled'], 1); ?>> Saya menyetujui biaya ini dan membuka asisten untuk member Pro</label></p>
                    <?php if ($missing !== []) : ?>
                        <p><strong>Belum bisa dinyalakan:</strong></p>
                        <ul class="ul-disc">
                            <?php foreach ($missing as $item) : ?>
                                <li><?php echo esc_html($item); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <button class="button button-primary">Simpan</button>
                </form>
                <?php self::usage($settings['monthly_usd'], $error); ?>
                <?php self::prices(); ?>
                <section class="card rl-admin-wide">
                    <h2>Yang perlu disiapkan</h2>
                    <ol>
                        <li>Pasang plugin <strong>AI Provider for Anthropic</strong> buatan WordPress.org lewat Plugins &gt; Add New.</li>
                        <li>Buat kunci API di platform.claude.com dan isi saldo secukupnya. Pasang juga batas pemakaian di sana sebagai pengaman kedua.</li>
                        <li>Isi kunci itu di <strong>Settings &gt; Connectors</strong>. Jangan menaruhnya di kode atau mengirimnya lewat chat.</li>
                        <li>Salin teks di bawah ke Kebijakan Privasi lewat blok <strong>Custom HTML</strong>, lalu lengkapi bagian dalam kurung siku.</li>
                        <li>Isi formulir di atas tanpa mencentang persetujuan, simpan, lalu tekan Uji sambungan.</li>
                        <li>Selagi masih mati, tombolnya hanya tampil untukmu. Coba di pembahasan soal dan di <a href="<?php echo esc_url(Pages::url('asisten')); ?>">halaman asisten</a>, lalu centang persetujuannya bila sudah puas.</li>
                    </ol>
                    <p>Jangan memakai Google Gemini untuk situs ini. Syarat API-nya yang kami baca melarang pemakaian di situs yang mungkin dibuka orang di bawah 18 tahun.</p>
                    <textarea class="large-text code" rows="8" readonly aria-label="Teks kebijakan asisten"><?php echo esc_textarea((string) file_get_contents(RL_CORE_DIR . '/data/kebijakan-asisten.html')); ?></textarea>
                </section>
            </div>
        </div>
        <?php
    }

    /** @param array{reason?: string, at?: int} $error */
    private static function usage(float $budget, array $error): void
    {
        $rows = UsageLog::monthly();
        ?>
        <section class="card">
            <h2>Pemakaian bulan ini</h2>
            <p class="rl-number"><?php echo esc_html(self::usd(UsageLog::monthCost() / 1_000_000)); ?></p>
            <p>dari batas <?php echo esc_html(self::usd($budget)); ?>. Angka ini perkiraan dari harga yang kamu isi. Tagihan yang berlaku ada di akun penyedianya.</p>
            <?php if ($rows !== []) : ?>
                <table class="widefat striped">
                    <thead><tr><th>Bantuan</th><th>Terjawab</th><th>Gagal</th><th>Biaya</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row) : ?>
                            <tr>
                                <td><?php echo esc_html(AssistantTask::tryFrom($row->task)?->label() ?? $row->task); ?></td>
                                <td><?php echo esc_html($row->done); ?></td>
                                <td><?php echo esc_html($row->failed); ?></td>
                                <td><?php echo esc_html(self::usd((int) $row->cost / 1_000_000)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <?php if (isset($error['reason'], $error['at'])) : ?>
                <p>Kegagalan terakhir <?php echo esc_html(Time::show(gmdate(Time::DB_FORMAT, $error['at']), 'j F Y, H.i')); ?>: <code><?php echo esc_html($error['reason']); ?></code></p>
            <?php endif; ?>
            <?php foreach (['rl_asisten_uji' => 'Uji sambungan', 'rl_asisten_bersih' => 'Hapus jawaban tersimpan'] as $action => $label) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block">
                    <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">
                    <?php wp_nonce_field($action); ?>
                    <button class="button"><?php echo esc_html($label); ?></button>
                </form>
            <?php endforeach; ?>
            <p class="description">Uji sambungan mengirim satu pertanyaan pendek dan memakai sedikit saldo. Penjelasan soal disimpan supaya pertanyaan yang sama tidak dibayar dua kali. Hapus simpanan itu bila isinya banyak yang keliru.</p>
        </section>
        <?php
    }

    private static function prices(): void
    {
        ?>
        <section class="card rl-admin-wide">
            <h2>Perkiraan biaya</h2>
            <table class="widefat striped">
                <thead><tr><th>Model</th><th>Harga masuk</th><th>Harga keluar</th><th>Satu jawaban</th><th>Satu member, 10 pertanyaan setiap hari selama 30 hari</th></tr></thead>
                <tbody>
                    <?php foreach (self::KNOWN_PRICES as $model => [$note, $in, $out]) : ?>
                        <?php $answer = (self::USUAL_INPUT * $in + self::USUAL_OUTPUT * $out) / 1_000_000; ?>
                        <tr>
                            <td><code><?php echo esc_html($model); ?></code> <?php echo esc_html($note); ?></td>
                            <td><?php echo esc_html(self::usd($in)); ?></td>
                            <td><?php echo esc_html(self::usd($out)); ?></td>
                            <td><?php echo esc_html(self::usd($answer, 4)); ?></td>
                            <td><?php echo esc_html(self::usd($answer * 300)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p>Harga dicatat Desember 2026 dan belum termasuk pajak. Periksa lagi sebelum menyalakan. Biaya per jawaban adalah hitungan kami, bukan hasil pemakaian sungguhan, jadi bandingkan dengan harga paket Pro. Pilihan tanpa biaya: biarkan mati. Pembahasan, jalur belajar, dan rekomendasi materi tetap berjalan tanpa AI.</p>
        </section>
        <?php
    }

    private static function number(string $key, string $label, float|int $value, string $help, float $min = 0, float $max = 10000, float|string $step = 'any'): void
    {
        printf(
            '<p><label for="rl-%1$s">%2$s</label><br><input class="small-text" type="number" id="rl-%1$s" name="asisten[%1$s]" value="%3$s" min="%4$s" max="%5$s" step="%6$s">%7$s</p>',
            esc_attr($key),
            esc_html($label),
            esc_attr((string) $value),
            esc_attr((string) $min),
            esc_attr((string) $max),
            esc_attr((string) $step),
            $help === '' ? '' : '<br><small>' . esc_html($help) . '</small>',
        );
    }

    private static function usd(float $amount, int $decimals = 2): string
    {
        return '$' . number_format($amount, $decimals, ',', '.');
    }

    public static function save(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_asisten');

        $input = (array) wp_unslash($_POST['asisten'] ?? []);
        AssistantSettings::save($input);
        $isRefused = ! empty($input['enabled']) && ! AssistantSettings::isOn();
        AuditLog::record('assistant_saved', detail: AssistantSettings::isOn() ? 'menyala' : 'mati');
        Notice::flash($isRefused ? 'Isian disimpan, tetapi asisten belum bisa dinyalakan.' : 'Pengaturan asisten disimpan.', $isRefused, $isRefused ? AssistantSettings::missing() : []);
        self::back();
    }

    public static function test(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_asisten_uji');

        try {
            Notice::flash('Tersambung. Jawaban model: ' . ModelGateway::test(get_current_user_id()));
        } catch (ExamError) {
            Notice::flash('Belum tersambung. Periksa kunci, saldo, nama model, dan batas biaya per bulan. Alasannya ada di bagian Pemakaian.', true);
        }

        self::back();
    }

    public static function forget(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_asisten_bersih');
        UsageLog::forgetAnswers();
        Notice::flash('Jawaban tersimpan dihapus. Pertanyaan berikutnya dijawab baru.');
        self::back();
    }

    private static function back(): never
    {
        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }
}
