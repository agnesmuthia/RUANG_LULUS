<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

/** Memuat file di folder templates/ dan mengembalikan HTML-nya. */
final class View
{
    /** @param array<string, mixed> $data Tersedia di template sebagai $data['...']. */
    public static function render(string $template, array $data = []): string
    {
        ob_start();
        (static function (string $file, array $data): void {
            require $file;
        })(RL_CORE_DIR . "/templates/{$template}.php", $data);

        return (string) ob_get_clean();
    }

    /**
     * $name tidak boleh memakai kata khusus WordPress seperti name, year, day, atau page.
     * WordPress membacanya dari formulir sebagai alamat halaman, lalu menampilkan "tidak ditemukan".
     *
     * @param array<string, string|int|bool> $attributes
     */
    public static function field(string $name, string $label, string $type = 'text', string $hint = '', array $attributes = []): void
    {
        $error = FormState::error($name);
        $described = array_filter([
            $hint !== '' ? "rl-{$name}-petunjuk" : '',
            $error !== '' ? "rl-{$name}-salah" : '',
        ]);
        $attributes += [
            'type' => $type,
            'name' => $name,
            'id' => "rl-{$name}",
            'value' => $type === 'password' ? '' : FormState::old($name),
            'aria-describedby' => implode(' ', $described),
            'aria-invalid' => $error !== '' ? 'true' : '',
        ];

        printf('<div class="rl-isian"><label for="rl-%s">%s</label><input', esc_attr($name), esc_html($label));

        foreach ($attributes as $key => $value) {
            if ($value === true) {
                printf(' %s', esc_attr($key));
            } elseif ($value !== '' && $value !== false) {
                printf(' %s="%s"', esc_attr($key), esc_attr((string) $value));
            }
        }

        echo '>';

        if ($hint !== '') {
            printf('<small id="rl-%s-petunjuk">%s</small>', esc_attr($name), esc_html($hint));
        }

        if ($error !== '') {
            printf('<p class="rl-salah" id="rl-%s-salah">%s</p>', esc_attr($name), esc_html($error));
        }

        echo '</div>';
    }

    /** @param array<int|string, array<int|string, string>> $groups Nama kelompok => [nilai => teks]. */
    public static function select(string $name, string $label, array $groups, string $hint = ''): void
    {
        $error = FormState::error($name);

        printf(
            '<div class="rl-isian"><label for="rl-%1$s">%2$s</label><select name="%1$s" id="rl-%1$s" aria-describedby="rl-%1$s-petunjuk%3$s"%4$s><option value="">Pilih dulu</option>',
            esc_attr($name),
            esc_html($label),
            $error === '' ? '' : esc_attr(" rl-{$name}-salah"),
            $error === '' ? '' : ' aria-invalid="true"',
        );

        foreach ($groups as $group => $options) {
            printf('<optgroup label="%s">', esc_attr((string) $group));

            foreach ($options as $value => $option) {
                printf('<option value="%s"%s>%s</option>', esc_attr((string) $value), selected((string) $value, FormState::old($name), false), esc_html($option));
            }

            echo '</optgroup>';
        }

        printf('</select><small id="rl-%s-petunjuk">%s</small>', esc_attr($name), esc_html($hint));

        if ($error !== '') {
            printf('<p class="rl-salah" id="rl-%s-salah">%s</p>', esc_attr($name), esc_html($error));
        }

        echo '</div>';
    }

    /** Tanggal lahir dalam tiga pilihan, karena kalender bawaan Safari dan HP lama sekali untuk mundur puluhan tahun. */
    public static function birthDate(string $label, string $hint): void
    {
        $error = FormState::error('birth_date');
        $old = array_map(intval(...), explode('-', FormState::old('birth_date'))) + [0, 0, 0];
        $year = (int) wp_date('Y');
        $years = range($year, $year - 100);
        $months = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $parts = [
            ['birth_day', 'Tanggal', 'bday-day', array_combine(range(1, 31), range(1, 31)), $old[2]],
            ['birth_month', 'Bulan', 'bday-month', array_combine(range(1, 12), $months), $old[1]],
            ['birth_year', 'Tahun', 'bday-year', array_combine($years, $years), $old[0]],
        ];

        printf(
            '<fieldset class="rl-isian rl-tanggal" aria-describedby="rl-birth_date-petunjuk%s"><legend style="white-space:nowrap">%s</legend><div>',
            $error === '' ? '' : ' rl-birth_date-salah',
            esc_html($label),
        );

        foreach ($parts as [$name, $text, $autocomplete, $options, $selected]) {
            printf(
                '<select name="%s" id="rl-%1$s" aria-label="%s" autocomplete="%s" required%s><option value="">%2$s</option>',
                esc_attr($name),
                esc_attr($text),
                esc_attr($autocomplete),
                $error === '' ? '' : ' aria-invalid="true"',
            );

            foreach ($options as $value => $option) {
                printf('<option value="%d"%s>%s</option>', $value, selected($value, $selected, false), esc_html((string) $option));
            }

            echo '</select>';
        }

        printf('</div><small id="rl-birth_date-petunjuk">%s</small>', esc_html($hint));

        if ($error !== '') {
            printf('<p class="rl-salah" id="rl-birth_date-salah">%s</p>', esc_html($error));
        }

        echo '</fieldset>';
    }

    /** Input tersembunyi wajib untuk setiap formulir: nama aksi dan nonce. */
    public static function action(string $action): void
    {
        printf('<input type="hidden" name="rl_aksi" value="%s">', esc_attr($action));
        wp_nonce_field("rl_{$action}", '_rl_nonce', false);
    }

    public static function alert(): void
    {
        if (FormState::error() !== '') {
            printf('<p class="rl-pesan rl-pesan-salah" role="alert">%s</p>', esc_html(FormState::error()));
        } elseif (FormState::hasErrors()) {
            echo '<p class="rl-pesan rl-pesan-salah" role="alert">Ada isian yang perlu diperbaiki. Lihat keterangan di bawah kolomnya.</p>';
        }
    }
}
