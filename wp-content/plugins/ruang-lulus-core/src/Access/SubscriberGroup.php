<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

/** Kelompok pelanggan yang dipantau admin di halaman Siswa dan Ringkasan. */
enum SubscriberGroup: string
{
    case Premium = 'premium';
    case Pro = 'pro';
    case Ending = 'akan-habis';
    case Ended = 'sudah-habis';

    public function label(): string
    {
        return match ($this) {
            self::Premium => 'Premium',
            self::Pro => 'Pro',
            self::Ending => 'Akan habis',
            self::Ended => 'Sudah habis',
        };
    }
}
