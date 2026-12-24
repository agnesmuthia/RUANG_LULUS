<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

enum CategoryStatus: string
{
    case Open = 'dibuka';
    case Next = 'berikutnya';
    case Preparing = 'disiapkan';
    case Hidden = 'disembunyikan';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Sudah dibuka',
            self::Next => 'Dibuka lebih dulu',
            self::Preparing => 'Sedang disiapkan',
            self::Hidden => 'Disembunyikan',
        };
    }
}
