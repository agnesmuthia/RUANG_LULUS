<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Front\Seo;
use WP_Term;

/** Kolom tambahan pada layar edit kategori di wp-admin. */
final class CategoryFields
{
    private const string NONCE = 'rl_category_fields';

    public static function register(): void
    {
        $taxonomy = CategoryTaxonomy::NAME;

        add_action("{$taxonomy}_add_form_fields", static fn () => self::render(null));
        add_action("{$taxonomy}_edit_form_fields", self::render(...));
        add_action("created_{$taxonomy}", self::save(...));
        add_action("edited_{$taxonomy}", self::save(...));
        add_filter("manage_edit-{$taxonomy}_columns", self::columns(...));
        add_filter("manage_{$taxonomy}_custom_column", self::column(...), 10, 3);
    }

    private static function render(?WP_Term $term): void
    {
        $category = $term ? Category::fromTerm($term) : null;
        $status = $category->status ?? CategoryStatus::Preparing;

        ob_start();
        ?>
        <select name="rl_status" id="rl-status">
            <?php foreach (CategoryStatus::cases() as $case) : ?>
                <option value="<?php echo esc_attr($case->value); ?>" <?php selected($case->value, $status->value); ?>>
                    <?php echo esc_html($case->label()); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description">Pilih "Sudah dibuka" hanya bila soal atau materinya sudah terbit. Kategori lain tidak diindeks Google.</p>
        <?php
        $statusField = (string) ob_get_clean();
        $orderField = sprintf(
            '<input type="number" min="0" name="rl_order" id="rl-order" value="%d"><p class="description">Angka kecil tampil lebih dulu.</p>',
            $category->order ?? 0,
        );

        $meta = static fn (string $key): string => $term ? (string) get_term_meta($term->term_id, $key, true) : '';
        $titleField = sprintf(
            '<input type="text" maxlength="70" name="rl_seo_title" id="rl-seo-title" value="%s" placeholder="%s"><p class="description">Boleh kosong. Judul di hasil pencarian Google, idealnya di bawah 60 huruf.</p>',
            esc_attr($meta(CategoryTaxonomy::META_SEO_TITLE)),
            esc_attr($category ? Seo::categoryTitle($category) : ''),
        );
        $descriptionField = sprintf(
            '<textarea rows="3" maxlength="200" name="rl_seo_description" id="rl-seo-description">%s</textarea><p class="description">Boleh kosong. Satu atau dua kalimat, idealnya di bawah 160 huruf. Bila kosong, keterangan kategori yang dipakai.</p>',
            esc_textarea($meta(CategoryTaxonomy::META_SEO_DESCRIPTION)),
        );
        $fields = [
            'rl-status' => ['Status', $statusField],
            'rl-order' => ['Urutan', $orderField],
            'rl-seo-title' => ['Judul di Google', $titleField],
            'rl-seo-description' => ['Deskripsi di Google', $descriptionField],
        ];

        wp_nonce_field(self::NONCE, '_rl_category_nonce');

        foreach ($fields as $id => [$label, $field]) {
            // $field sudah di-escape saat dibuat di atas.
            printf(
                $term
                    ? '<tr class="form-field"><th scope="row"><label for="%1$s">%2$s</label></th><td>%3$s</td></tr>'
                    : '<div class="form-field"><label for="%1$s">%2$s</label>%3$s</div>',
                esc_attr($id),
                esc_html($label),
                $field,
            );
        }
    }

    private static function save(int $termId): void
    {
        $nonce = sanitize_text_field(wp_unslash($_POST['_rl_category_nonce'] ?? ''));

        // Kategori juga bisa dibuat dari editor artikel atau seeder, yang tidak mengirim kolom ini.
        if (! Capability::ManageCategories->allowed() || ! wp_verify_nonce($nonce, self::NONCE)) {
            return;
        }

        update_term_meta($termId, CategoryTaxonomy::META_STATUS, sanitize_key(wp_unslash($_POST['rl_status'] ?? '')));
        update_term_meta($termId, CategoryTaxonomy::META_ORDER, absint($_POST['rl_order'] ?? 0));
        update_term_meta($termId, CategoryTaxonomy::META_SEO_TITLE, sanitize_text_field(wp_unslash($_POST['rl_seo_title'] ?? '')));
        update_term_meta($termId, CategoryTaxonomy::META_SEO_DESCRIPTION, sanitize_text_field(wp_unslash($_POST['rl_seo_description'] ?? '')));
        Catalog::forget();
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    private static function columns(array $columns): array
    {
        unset($columns['description']);

        return $columns + ['rl_status' => 'Status'];
    }

    private static function column(string $content, string $column, int $termId): string
    {
        $term = get_term($termId, CategoryTaxonomy::NAME);

        return $column === 'rl_status' && $term instanceof WP_Term
            ? esc_html(Category::fromTerm($term)->status->label())
            : $content;
    }
}
