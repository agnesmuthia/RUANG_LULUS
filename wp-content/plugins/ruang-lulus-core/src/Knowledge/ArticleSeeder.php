<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\CategoryTaxonomy;

/** Membuat satu draf contoh dan merapikan rubrik lama, masing-masing satu kali. */
final class ArticleSeeder
{
    private const string OPTION = 'rl_seeded_articles';
    private const string RETIRED = 'rl_retired_rubrics';

    /** Nama file di data/pojok-ilmu/ => judul, ringkasan, dan kunci kategori ujiannya. */
    private const array DRAFTS = [
        'pola-angka-kotak' => [
            'Cara menemukan pola angka dalam kotak',
            'Tiga langkah untuk mencari aturan pada soal angka dalam kotak, lengkap dengan contoh yang dihitung baris demi baris.',
            'asn/cpns/tiu/numerik',
        ],
    ];

    public static function run(): void
    {
        self::retireRubrics();

        if (get_option(self::OPTION)) {
            return;
        }

        $categories = (array) get_option('rl_seeded_categories', []);
        $author = (int) (get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1, 'orderby' => 'ID'])[0] ?? 0);

        foreach (self::DRAFTS as $file => [$title, $excerpt, $category]) {
            $id = wp_insert_post([
                'post_type' => Article::NAME,
                'post_status' => 'draft',
                'post_author' => $author,
                'post_title' => $title,
                'post_excerpt' => $excerpt,
                'post_content' => (string) file_get_contents(RL_CORE_DIR . "/data/pojok-ilmu/{$file}.html"),
            ]);
            // Lewat fungsi ini, bukan tax_input, karena pemasangan bisa berjalan tanpa pengguna yang masuk.
            wp_set_object_terms($id, array_filter([(int) ($categories[$category] ?? 0)]), CategoryTaxonomy::NAME);
        }

        update_option(self::OPTION, 1, false);
    }

    /** Tulisan Sejarah dan Fakta Unik yang sudah terbit kembali menjadi draf. Isinya tidak dihapus. */
    private static function retireRubrics(): void
    {
        if (get_option(self::RETIRED)) {
            return;
        }

        $posts = get_posts([
            'post_type' => Article::NAME,
            'post_status' => ['publish', 'future', 'pending', 'private'],
            'numberposts' => -1,
            'tax_query' => [['taxonomy' => Article::RUBRIC, 'field' => 'slug', 'terms' => ['sejarah', 'fakta-unik']]],
        ]);

        foreach ($posts as $post) {
            wp_update_post(['ID' => $post->ID, 'post_status' => 'draft']);
        }

        update_option(self::RETIRED, 1, false);
    }
}
