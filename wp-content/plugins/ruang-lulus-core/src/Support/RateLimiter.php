<?php

declare(strict_types=1);

namespace RuangLulus\Core\Support;

use RuangLulus\Core\Database\Table;

/** Pembatas percobaan. Penambahan hitungan bersifat atomik sehingga aman dari permintaan serentak. */
final class RateLimiter
{
    /** Menambah satu hitungan dan mengembalikan jumlah percobaan pada jendela waktu berjalan. */
    public static function hit(string $key, int $windowSeconds): int
    {
        global $wpdb;

        $bucket = self::bucket($key);
        $now = Time::now();

        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (bucket, hits, expires_at) VALUES (%s, 1, %s)
             ON DUPLICATE KEY UPDATE
                hits = IF(expires_at <= %s, 1, hits + 1),
                expires_at = IF(expires_at <= %s, VALUES(expires_at), expires_at)',
            Table::RateLimits->name(),
            $bucket,
            Time::now("+{$windowSeconds} seconds"),
            $now,
            $now,
        ));

        return self::count($key);
    }

    public static function count(string $key): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT hits FROM %i WHERE bucket = %s AND expires_at > %s',
            Table::RateLimits->name(),
            self::bucket($key),
            Time::now(),
        ));
    }

    public static function clear(string $key): void
    {
        global $wpdb;

        $wpdb->delete(Table::RateLimits->name(), ['bucket' => self::bucket($key)]);
    }

    public static function purgeExpired(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE expires_at <= %s', Table::RateLimits->name(), Time::now()));
    }

    /**
     * Alamat IP pengunjung. Sengaja hanya REMOTE_ADDR karena header seperti X-Forwarded-For bisa dipalsukan.
     * Bila situs berada di belakang Cloudflare, minta hosting meneruskan IP asli ke REMOTE_ADDR.
     */
    public static function clientIp(): string
    {
        return sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    }

    /** IP dan email hanya disimpan sebagai hash. */
    private static function bucket(string $key): string
    {
        return hash_hmac('sha256', $key, wp_salt('nonce'));
    }
}
