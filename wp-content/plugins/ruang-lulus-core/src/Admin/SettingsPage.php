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
                    self::row('instagram', 'Akun Instagram', 'text', 'Nama akunnya saja, misalnya agnst1. Tampil di kaki situs.');
                    self::row('announcement', 'Pengumuman di dasbor siswa', 'text', 'Kosongkan bila tidak ada pengumuman.');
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
