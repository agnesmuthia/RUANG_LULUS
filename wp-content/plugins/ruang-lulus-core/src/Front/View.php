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

    /** @param array<string, string|int|bool> $attributes */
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
