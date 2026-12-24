<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Database menyimpan UTC, tampilan memakai zona waktu situs. */
final class Time
{
    public const string DB_FORMAT = 'Y-m-d H:i:s';

    public static function now(string $modifier = 'now'): string
    {
        return new DateTimeImmutable($modifier, new DateTimeZone('UTC'))->format(self::DB_FORMAT);
    }
}
