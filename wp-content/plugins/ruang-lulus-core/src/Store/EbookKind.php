<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

/** Jenis isi rak E-book. Dipilih pengelola di RUANG LULUS > E-book. */
enum EbookKind: string
{
    case Ebook = 'ebook';
    case Lesson = 'rpp';
    case Article = 'artikel';

    public function label(): string
    {
        return match ($this) {
            self::Ebook => 'E-book',
            self::Lesson => 'RPP dan perangkat ajar',
            self::Article => 'Artikel',
        };
    }
}
