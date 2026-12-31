<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Support\Time;

final class OrderRepository
{
    /** Pesanan yang belum dibayar selewat ini dianggap kedaluwarsa. */
    public const int VALID_HOURS = 48;

    /** @param array<string, string|int> $data */
    public static function create(array $data): int
    {
        global $wpdb;

        $wpdb->insert(Table::Orders->name(), [...$data, 'status' => OrderStatus::Pending->value, 'created_at' => Time::now()]);

        return (int) $wpdb->insert_id;
    }

    /** Nama yang dibeli, misalnya "Premium CPNS" atau "E-book Peta Belajar TWK". */
    public static function title(object $order): string
    {
        return (int) $order->ebook_id > 0
            ? 'E-book ' . (EbookRepository::find((int) $order->ebook_id)->title ?? 'yang sudah dihapus')
            : Entitlements::packageName($order);
    }

    public static function find(int $id): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Orders->name(), $id));
    }

    public static function findByCode(string $code): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', Table::Orders->name(), $code));
    }

    /** Hanya mengembalikan pesanan milik pengguna itu. */
    public static function findOwned(string $code, int $userId): ?object
    {
        global $wpdb;

        return $userId <= 0 ? null : $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE code = %s AND user_id = %d',
            Table::Orders->name(),
            $code,
            $userId,
        ));
    }

    /** @return list<object> */
    public static function forUser(int $userId, int $limit = 5): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT %d',
            Table::Orders->name(),
            $userId,
            $limit,
        ));
    }

    /** Pesanan yang masih perlu tindakan: belum dibayar dan belum kedaluwarsa, sedang diperiksa, atau ditolak dalam sepekan ini. */
    public static function openFor(int $userId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE user_id = %d AND (status = 'claimed' OR (status = 'pending' AND created_at > %s)
             OR (status = 'rejected' AND decided_at > %s)) ORDER BY id DESC LIMIT 1",
            Table::Orders->name(),
            $userId,
            Time::now('-' . self::VALID_HOURS . ' hours'),
            Time::now('-7 days'),
        ));
    }

    /** @return list<object> Yang menunggu diperiksa tampil paling atas. */
    public static function latest(int $limit = 100): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status <> 'cancelled' ORDER BY status = 'claimed' DESC, id DESC LIMIT %d",
            Table::Orders->name(),
            $limit,
        ));
    }

    public static function countClaimed(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = 'claimed'", Table::Orders->name()));
    }

    /** @return list<int> Jumlah bayar yang sedang dipakai pesanan lain, supaya setiap transfer bisa dibedakan. */
    public static function usedAmounts(): array
    {
        global $wpdb;

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT amount FROM %i WHERE status IN ('claimed', 'rejected') OR (status = 'pending' AND created_at > %s)",
            Table::Orders->name(),
            Time::now('-' . self::VALID_HOURS . ' hours'),
        )));
    }

    public static function cancelUnpaid(int $userId): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'cancelled' WHERE user_id = %d AND status IN ('pending', 'rejected')",
            Table::Orders->name(),
            $userId,
        ));
    }

    /**
     * Mengubah status hanya bila status sekarang masih sesuai. Dua klik bersamaan hanya berhasil sekali.
     *
     * @param list<OrderStatus> $from
     * @param array<string, string|int> $data
     */
    public static function move(int $id, array $from, OrderStatus $to, array $data = []): bool
    {
        global $wpdb;

        $data = ['status' => $to->value, ...$data];
        $sets = implode(', ', array_map(static fn (string|int $value): string => is_int($value) ? '%i = %d' : '%i = %s', $data));
        $marks = implode(',', array_fill(0, count($from), '%s'));
        $args = [Table::Orders->name()];

        foreach ($data as $column => $value) {
            array_push($args, $column, $value);
        }

        return $wpdb->query($wpdb->prepare(
            "UPDATE %i SET {$sets} WHERE id = %d AND status IN ({$marks})",
            [...$args, $id, ...array_column($from, 'value')],
        )) === 1;
    }

    public static function isExpired(object $order): bool
    {
        return $order->status === OrderStatus::Pending->value && $order->created_at <= Time::now('-' . self::VALID_HOURS . ' hours');
    }

    /** Catatan uang masuk disimpan untuk pembukuan, tetapi tidak lagi menunjuk orangnya. */
    public static function anonymize(int $userId): void
    {
        global $wpdb;

        $wpdb->update(Table::Orders->name(), ['user_id' => 0, 'payer_name' => '', 'note' => ''], ['user_id' => $userId]);
    }
}
