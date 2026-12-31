<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

/** E-book milik setiap akun. Satu-satunya tempat untuk menanyakan "boleh mengunduh ini?". */
final class Library
{
    /** Yang sudah dimiliki tetap bisa diunduh walaupun e-booknya berhenti dijual. */
    public static function canDownload(int $userId, Ebook $ebook): bool
    {
        // E-book gratis yang sudah terbit dibagikan ke siapa saja, tanpa akun.
        if ($ebook->isPublished && $ebook->isFree()) {
            return true;
        }

        return $userId > 0 && (
            self::owns($userId, $ebook->id)
            || ($ebook->isPublished && $ebook->isFreeForPro && MembershipAccess::displayTier($userId) === Tier::Pro)
        );
    }

    public static function owns(int $userId, int $ebookId): bool
    {
        global $wpdb;

        return $userId > 0 && (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE user_id = %d AND ebook_id = %d AND revoked_at IS NULL',
            Table::Library->name(),
            $userId,
            $ebookId,
        ));
    }

    public static function give(int $userId, int $ebookId, string $origin): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (user_id, ebook_id, origin, created_at) VALUES (%d, %d, %s, %s)
             ON DUPLICATE KEY UPDATE origin = IF(revoked_at IS NULL, origin, VALUES(origin)), revoked_at = NULL',
            Table::Library->name(),
            $userId,
            $ebookId,
            $origin,
            Time::now(),
        ));
        AuditLog::record('ebook_given', 'user', $userId, "e-book {$ebookId}, {$origin}");
    }

    public static function revoke(int $userId, int $ebookId): void
    {
        global $wpdb;

        $revoked = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET revoked_at = %s WHERE user_id = %d AND ebook_id = %d AND revoked_at IS NULL',
            Table::Library->name(),
            Time::now(),
            $userId,
            $ebookId,
        ));
        $revoked && AuditLog::record('ebook_revoked', 'user', $userId, "e-book {$ebookId}");
    }

    public static function countDownload(int $userId, int $ebookId): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET downloads = downloads + 1 WHERE user_id = %d AND ebook_id = %d',
            Table::Library->name(),
            $userId,
            $ebookId,
        ));
    }

    /** @return list<object{ebook: Ebook, origin: string, created_at: string}> */
    public static function ownedBy(int $userId): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT ebook_id, origin, created_at FROM %i WHERE user_id = %d AND revoked_at IS NULL ORDER BY created_at DESC, id DESC',
            Table::Library->name(),
            $userId,
        ));

        return array_values(array_filter(array_map(static function (object $row): ?object {
            $ebook = EbookRepository::find((int) $row->ebook_id);

            return $ebook === null ? null : (object) ['ebook' => $ebook, 'origin' => $row->origin, 'created_at' => $row->created_at];
        }, $rows)));
    }

    /** @return list<Ebook> E-book yang terbuka karena paket Pro, di luar yang sudah dimiliki. */
    public static function includedWithPro(int $userId): array
    {
        return MembershipAccess::displayTier($userId) === Tier::Pro
            ? array_values(array_filter(EbookRepository::published(), static fn (Ebook $ebook): bool => $ebook->isFreeForPro && ! self::owns($userId, $ebook->id)))
            : [];
    }

    /** @return array<int, int> Jumlah pemilik per e-book. */
    public static function counts(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT ebook_id, COUNT(*) AS total FROM %i WHERE revoked_at IS NULL GROUP BY ebook_id', Table::Library->name()));

        return array_map(intval(...), array_column($rows, 'total', 'ebook_id'));
    }
}
