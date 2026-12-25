<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

/** Satu halaman yang boleh muncul di mesin pencari. */
final readonly class SitePage
{
    /** @param int|null $words Kosong bila isinya dibuat otomatis, misalnya daftar simulasi. */
    public function __construct(
        public string $name,
        public string $url,
        public string $title,
        public string $description,
        public string $editUrl,
        public string $changed,
        public ?int $words = null,
        public int $postId = 0,
    ) {
    }

    /** Berubah setiap kali judul, deskripsi, atau isinya diperbarui. */
    public function fingerprint(): string
    {
        return md5(implode('|', [$this->title, $this->description, $this->changed]));
    }
}
