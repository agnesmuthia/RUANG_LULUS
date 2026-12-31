<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Plans\Plan;
use WP_Post;

/** Satu e-book beserta harga dan cara menjualnya. */
final readonly class Ebook
{
    public const string META = '_rl_ebook';
    public const array DEFAULTS = [
        'price' => 0, 'sale_price' => null, 'lynk_url' => '', 'file' => '', 'file_name' => '', 'file_size' => 0,
        'pages' => 0, 'contents' => '', 'preview_id' => 0, 'pro_free' => 0, 'kind' => 'ebook', 'subject' => '',
    ];

    /** @param list<string> $contents Daftar isi, satu baris per bab. */
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public string $url,
        public string $summary,
        public bool $isPublished,
        public int $price,
        public ?int $salePrice,
        public string $lynkUrl,
        public string $file,
        public string $fileName,
        public int $fileSize,
        public int $pages,
        public array $contents,
        public int $previewId,
        public bool $isFreeForPro,
        public EbookKind $kind,
        /** Mata pelajaran atau topik, misalnya "Matematika". Boleh kosong. */
        public string $subject,
    ) {
    }

    public static function fromPost(WP_Post $post): self
    {
        $meta = array_merge(self::DEFAULTS, (array) (get_post_meta($post->ID, self::META, true) ?: []));

        return new self(
            $post->ID,
            wp_specialchars_decode($post->post_title, ENT_QUOTES),
            $post->post_name,
            (string) get_permalink($post),
            wp_specialchars_decode($post->post_excerpt, ENT_QUOTES),
            $post->post_status === 'publish',
            (int) $meta['price'],
            $meta['sale_price'] === null ? null : (int) $meta['sale_price'],
            (string) $meta['lynk_url'],
            (string) $meta['file'],
            (string) $meta['file_name'],
            (int) $meta['file_size'],
            (int) $meta['pages'],
            array_values(array_filter(array_map(trim(...), explode("\n", (string) $meta['contents'])))),
            (int) $meta['preview_id'],
            (bool) $meta['pro_free'],
            EbookKind::tryFrom((string) $meta['kind']) ?? EbookKind::Ebook,
            (string) $meta['subject'],
        );
    }

    public function isFree(): bool
    {
        return $this->price === 0;
    }

    /** Artikel tanpa file: cukup dibaca, tidak ada yang diunduh atau dibeli. */
    public function isReadingOnly(): bool
    {
        return $this->kind === EbookKind::Article && $this->file === '' && $this->lynkUrl === '';
    }

    /** Harga untuk semua orang, sesudah diskon bila ada. */
    public function due(): int
    {
        return $this->salePrice ?? $this->price;
    }

    public function priceLabel(): string
    {
        return match (true) {
            $this->isReadingOnly() => 'Baca gratis',
            $this->isFree() => 'Gratis',
            default => Plan::rupiah($this->due()),
        };
    }

    /** Ujian yang dibahas, untuk pengelompokan dan warna sampul. */
    public function category(): ?Category
    {
        $terms = get_the_terms($this->id, CategoryTaxonomy::NAME) ?: [];

        return is_array($terms) && $terms !== [] ? Catalog::find($terms[0]->term_id) : null;
    }

    /** PDF atau EPUB. */
    public function format(): string
    {
        return strtoupper(pathinfo($this->fileName, PATHINFO_EXTENSION));
    }

    public function previewUrl(): string
    {
        return $this->previewId > 0 ? (string) wp_get_attachment_url($this->previewId) : '';
    }
}
