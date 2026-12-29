<?php

declare(strict_types=1);

namespace RuangLulus\Core\Marketing;

/** Tempat iklan dipasang. Nilainya menjadi utm_source, supaya tautannya juga terbaca alat statistik lain. */
enum Channel: string
{
    case Google = 'google';
    case Meta = 'meta';
    case TikTok = 'tiktok';
    case WhatsApp = 'whatsapp';
    case Other = 'lain';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Meta => 'Instagram dan Facebook',
            self::TikTok => 'TikTok',
            self::WhatsApp => 'WhatsApp',
            self::Other => 'Lainnya',
        };
    }

    public function medium(): string
    {
        return match ($this) {
            self::Google => 'cpc',
            self::Meta, self::TikTok => 'paid_social',
            self::WhatsApp => 'pesan',
            self::Other => 'iklan',
        };
    }
}
