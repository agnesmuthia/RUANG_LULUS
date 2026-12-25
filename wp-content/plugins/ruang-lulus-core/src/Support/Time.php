<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Database menyimpan UTC, tampilan memakai zona waktu situs. */
final class Time
{
    private const array NAMES = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        'January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli',
        'August' => 'Agustus', 'October' => 'Oktober', 'December' => 'Desember',
        'Aug' => 'Agu', 'Oct' => 'Okt', 'Dec' => 'Des',
    ];

    public const string DB_FORMAT = 'Y-m-d H:i:s';

    public static function now(string $modifier = 'now'): string
    {
        return new DateTimeImmutable($modifier, new DateTimeZone('UTC'))->format(self::DB_FORMAT);
    }

    /** Waktu UTC dari database menjadi tanggal setempat berbahasa Indonesia, apa pun bahasa WordPress-nya. */
    public static function show(string $utc, string $format): string
    {
        return strtr((string) wp_date($format, (int) strtotime("{$utc} UTC")), self::NAMES);
    }

    /** Awal hari ini menurut zona waktu situs, dalam UTC. */
    public static function startOfToday(): string
    {
        return self::startOf('today');
    }

    /** Awal pekan ini, Senin pukul 00.00 menurut zona waktu situs, dalam UTC. */
    public static function startOfWeek(): string
    {
        return self::startOf('monday this week');
    }

    /** Tanggal 1 bulan ini pukul 00.00 menurut zona waktu situs, dalam UTC. */
    public static function startOfMonth(): string
    {
        return self::startOf('first day of this month');
    }

    private static function startOf(string $day): string
    {
        return current_datetime()->modify($day)->setTime(0, 0)->setTimezone(new DateTimeZone('UTC'))->format(self::DB_FORMAT);
    }
}
