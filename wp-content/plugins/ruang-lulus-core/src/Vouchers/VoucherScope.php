<?php

declare(strict_types=1);

namespace RuangLulus\Core\Vouchers;

use RuangLulus\Core\Access\Tier;

/** Apa yang boleh dibeli dengan sebuah voucher. */
enum VoucherScope: string
{
    case All = 'all';
    case Plans = 'plans';
    case Premium = 'premium';
    case Pro = 'pro';
    case Ebooks = 'ebooks';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Semua pembelian',
            self::Plans => 'Langganan Premium dan Pro',
            self::Premium => 'Langganan Premium',
            self::Pro => 'Langganan Pro',
            self::Ebooks => 'E-book',
        };
    }

    /** @param Tier|null $tier Null berarti yang dibeli adalah e-book. */
    public function covers(?Tier $tier): bool
    {
        return match ($this) {
            self::All => true,
            self::Plans => $tier !== null,
            self::Premium => $tier === Tier::Premium,
            self::Pro => $tier === Tier::Pro,
            self::Ebooks => $tier === null,
        };
    }
}
