<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;

/** Diskon e-book untuk member. Bawaannya nol, dan diatur pengelola di RUANG LULUS > E-book. */
final class Pricing
{
    private const string OPTION = 'rl_ebook_discounts';
    public const int HIGHEST = 90;
    /** Jumlah terkecil yang masih wajar ditransfer. */
    public const int LOWEST_DUE = 1000;

    public static function percentFor(Tier $tier): int
    {
        return min(self::HIGHEST, max(0, (int) (((array) get_option(self::OPTION, []))[strtolower($tier->name)] ?? 0)));
    }

    public static function save(int $premium, int $pro): void
    {
        update_option(self::OPTION, ['premium' => min(self::HIGHEST, $premium), 'pro' => min(self::HIGHEST, $pro)], false);
    }

    public static function due(Ebook $ebook, Tier $tier): int
    {
        return $ebook->isFree() ? 0 : max(self::LOWEST_DUE, (int) round($ebook->due() * (100 - self::percentFor($tier)) / 100));
    }

    public static function dueFor(int $userId, Ebook $ebook): int
    {
        return self::due($ebook, MembershipAccess::displayTier($userId));
    }
}
