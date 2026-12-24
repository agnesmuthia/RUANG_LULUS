<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\CategoryTaxonomy;

/** Membuat tiga rubrik dan dua draf contoh, satu kali. Drafnya diperiksa dan diterbitkan sendiri oleh admin. */
final class ArticleSeeder
{
    private const string OPTION = 'rl_seeded_articles';

    /** Nama file di data/pojok-ilmu/ => judul, ringkasan, rubrik, dan kunci kategori ujiannya. */
    private const array DRAFTS = [
        'bulu-garuda' => [
            'Kenapa sayap Garuda berbulu 17 dan ekornya berbulu 8?',
            'Jumlah bulu Garuda Pancasila tidak dipilih asal. Angkanya ditulis dalam peraturan tahun 1951 dan menunjuk ke satu tanggal.',
            'fakta-unik',
            'asn/cpns/twk/pancasila',
        ],
        'pola-angka-kotak' => [
            'Cara menemukan pola angka dalam kotak',
            'Tiga langkah untuk mencari aturan pada soal angka dalam kotak, lengkap dengan contoh yang dihitung baris demi baris.',
            'materi-pelajaran',
            'asn/cpns/tiu/numerik',
        ],
    ];

    public static function run(): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        $rubrics = [];

        foreach (Article::RUBRICS as $slug => [$name, $description]) {
            $term = term_exists($slug, Article::RUBRIC) ?: wp_insert_term($name, Article::RUBRIC, compact('slug', 'description'));
            $rubrics[$slug] = is_array($term) ? (int) $term['term_id'] : 0;
        }

        $categories = (array) get_option('rl_seeded_categories', []);
        $author = (int) (get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1, 'orderby' => 'ID'])[0] ?? 0);

        foreach (self::DRAFTS as $file => [$title, $excerpt, $rubric, $category]) {
            $id = wp_insert_post([
                'post_type' => Article::NAME,
                'post_status' => 'draft',
                'post_author' => $author,
                'post_title' => $title,
                'post_excerpt' => $excerpt,
                'post_content' => (string) file_get_contents(RL_CORE_DIR . "/data/pojok-ilmu/{$file}.html"),
            ]);
            // Lewat fungsi ini, bukan tax_input, karena pemasangan bisa berjalan tanpa pengguna yang masuk.
            wp_set_object_terms($id, [$rubrics[$rubric]], Article::RUBRIC);
            wp_set_object_terms($id, array_filter([(int) ($categories[$category] ?? 0)]), CategoryTaxonomy::NAME);
        }

        update_option(self::OPTION, 1, false);
    }
}
