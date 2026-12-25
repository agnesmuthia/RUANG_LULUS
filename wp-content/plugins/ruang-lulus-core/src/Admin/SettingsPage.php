<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Support\Settings;

final class SettingsPage
{
    public static function render(): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>Pengaturan RUANG LULUS</h1>
            <?php settings_errors(); ?>
            <form method="post" action="options.php">
                <?php settings_fields('rl_settings'); ?>
                <table class="form-table" role="presentation">
                    <?php
                    self::row('operator_name', 'Nama pengelola', 'text', 'Tampil di kaki situs, misalnya nama badan usaha.');
                    self::row('contact_email', 'Email bantuan', 'email', 'Tampil di kaki situs dan di setiap email.');
                    self::row('request_email', 'Email penerima pesan', 'email', 'Tidak tampil di situs. Tujuan pesan dari halaman Hubungi kami. Bila kosong, pesan dikirim ke ' . get_option('admin_email') . '.');
                    self::row('instagram', 'Akun Instagram', 'text', 'Nama akunnya saja, misalnya agnst1. Tampil di kaki situs.');
                    self::row('google_verification', 'Kode Google Search Console', 'text', 'Tempel tag HTML atau kodenya dari Search Console supaya Google mengenali situs ini milikmu.');
                    self::row('announcement', 'Pengumuman di dasbor member', 'text', 'Kosongkan bila tidak ada pengumuman.');
                    self::row(
                        'min_age',
                        'Usia minimal pendaftar',
                        'number',
                        'Paling rendah 13 tahun. PP Tunas membatasi akun anak di bawah 13 tahun pada produk yang dirancang khusus untuk anak.',
                        ['min' => Settings::LOWEST_MIN_AGE, 'max' => Settings::ADULT_AGE],
                    );
                    self::row(
                        'source_review_days',
                        'Periksa ulang sumber setiap',
                        'number',
                        'Dalam hari. Sumber yang melewati batas ini ditandai di Ringkasan.',
                        ['min' => 1, 'max' => 365],
                    );
                    self::row(
                        'free_daily_questions',
                        'Kuota latihan gratis per hari',
                        'number',
                        'Jumlah soal latihan yang boleh dijawab akun gratis setiap hari.',
                        ['min' => 0, 'max' => 1000],
                    );
                    self::row(
                        'free_weekly_simulations',
                        'Simulasi gratis per 7 hari',
                        'number',
                        'Isi 0 bila simulasi hanya untuk Premium dan Pro.',
                        ['min' => 0, 'max' => 100],
                    );
                    self::row(
                        'free_bookmarks',
                        'Soal tersimpan untuk akun gratis',
                        'number',
                        'Premium dan Pro bisa menyimpan tanpa batas.',
                        ['min' => 0, 'max' => 1000],
                    );
                    ?>
                    <tr>
                        <th scope="row">Pembahasan untuk akun gratis</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Settings::OPTION . '[free_full_explanations]'); ?>" value="1"
                                    <?php checked(Settings::get('free_full_explanations'), 1); ?>>
                                Buka pembahasan lengkap dan analisis materi
                            </label>
                            <p class="description">Bila dimatikan, akun gratis tetap melihat kunci dan skornya. Uraian dan analisisnya hanya untuk Premium.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Materi</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Settings::OPTION . '[lessons_open]'); ?>" value="1"
                                    <?php checked(Settings::get('lessons_open'), 1); ?>>
                                Buka semua materi untuk semua orang
                            </label>
                            <p class="description">Bila dimatikan, tanda member dan batas <strong>More</strong> di setiap materi berlaku lagi.</p>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Settings::OPTION . '[skb_members]'); ?>" value="1"
                                    <?php checked(Settings::get('skb_members'), 1); ?>>
                                Materi SKB CPNS khusus Premium dan Pro
                            </label>
                            <p class="description">Berlaku walaupun materi lain dibuka untuk semua orang. Pengunjung dan akun gratis hanya melihat judul dan ringkasannya.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Papan peringkat</th>
                        <td>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(Settings::OPTION . '[leaderboard_open]'); ?>" value="1"
                                    <?php checked(Settings::get('leaderboard_open'), 1); ?>>
                                Buka papan peringkat
                            </label>
                            <p class="description">Hanya berisi member yang memilih ikut, dengan nama samaran.</p>
                        </td>
                    </tr>
                    <?php
                    ?>
                </table>
                <?php submit_button('Simpan pengaturan'); ?>
            </form>
        </div>
        <?php
    }

    /** @param array<string, int> $limits */
    private static function row(string $key, string $label, string $type, string $help, array $limits = []): void
    {
        ?>
        <tr>
            <th scope="row"><label for="rl-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
            <td>
                <input
                    class="<?php echo $type === 'number' ? 'small-text' : 'regular-text'; ?>"
                    type="<?php echo esc_attr($type); ?>"
                    id="rl-<?php echo esc_attr($key); ?>"
                    name="<?php echo esc_attr(Settings::OPTION . "[{$key}]"); ?>"
                    value="<?php echo esc_attr((string) Settings::get($key)); ?>"
                    <?php foreach ($limits as $attribute => $limit) : ?>
                        <?php printf('%s="%d" ', esc_attr($attribute), $limit); ?>
                    <?php endforeach; ?>
                >
                <p class="description"><?php echo esc_html($help); ?></p>
            </td>
        </tr>
        <?php
    }
}
