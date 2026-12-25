<?php

declare(strict_types=1);

namespace RuangLulus\Core\Vouchers;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Payments\OrderError;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Support\Time;

/** Voucher diskon. Potongannya selalu dihitung server saat pesanan dibuat. */
final class Vouchers
{
    public const string CODE = '/^[A-Z0-9]{3,20}$/';

    public static function clean(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    /**
     * Memeriksa voucher untuk satu pembelian dan mengembalikan barisnya.
     *
     * @param Tier|null $tier Null berarti e-book.
     */
    public static function check(string $code, int $userId, ?Tier $tier): object
    {
        $voucher = preg_match(self::CODE, $code) === 1 ? self::findByCode($code) : null;

        return match (true) {
            $voucher === null, ! $voucher->is_active => throw new OrderError('Kode voucher tidak ditemukan. Periksa lagi penulisannya.'),
            $voucher->starts_at !== null && $voucher->starts_at > Time::now() => throw new OrderError('Voucher ini belum berlaku.'),
            $voucher->ends_at !== null && $voucher->ends_at <= Time::now() => throw new OrderError('Masa berlaku voucher ini sudah habis.'),
            ! VoucherScope::from($voucher->scope)->covers($tier) => throw new OrderError('Voucher ini hanya untuk ' . lcfirst(VoucherScope::from($voucher->scope)->label()) . '.'),
            self::usedBy((int) $voucher->id, $userId) => throw new OrderError('Voucher ini sudah pernah kamu pakai.'),
            (int) $voucher->quota > 0 && self::used((int) $voucher->id, $userId) >= (int) $voucher->quota => throw new OrderError('Kuota voucher ini sudah habis.'),
            default => $voucher,
        };
    }

    /** Sisa yang dibayar tidak pernah di bawah batas terkecil. */
    public static function discount(object $voucher, int $price): int
    {
        $discount = $voucher->kind === 'percent' ? intdiv($price * (int) $voucher->value, 100) : (int) $voucher->value;

        return max(0, min($discount, $price - Pricing::LOWEST_DUE));
    }

    public static function describe(object $voucher): string
    {
        return $voucher->kind === 'percent' ? "{$voucher->value}%" : Plan::rupiah((int) $voucher->value);
    }

    public static function find(int $id): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Vouchers->name(), $id));
    }

    public static function findByCode(string $code): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', Table::Vouchers->name(), $code));
    }

    /** @return list<object> */
    public static function all(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY is_active DESC, id DESC', Table::Vouchers->name()));
    }

    /** @param array<string, string|int|null> $data */
    public static function save(array $data, int $id = 0): int
    {
        global $wpdb;

        if ($id > 0) {
            $wpdb->update(Table::Vouchers->name(), $data, ['id' => $id]);

            return $id;
        }

        $wpdb->insert(Table::Vouchers->name(), $data + ['created_at' => Time::now()]);

        return (int) $wpdb->insert_id;
    }

    /**
     * Kuota yang terpakai: pesanan lunas, sedang diperiksa, atau belum lewat batas bayar.
     *
     * @param int $buyerId Pesanan pembeli ini yang belum dibayar tidak dihitung, karena akan diganti pesanan barunya.
     */
    public static function used(int $id, int $buyerId = 0): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE voucher_id = %d AND (status IN ('paid', 'claimed') OR (user_id <> %d AND (status = 'rejected' OR (status = 'pending' AND created_at > %s))))",
            Table::Orders->name(),
            $id,
            $buyerId,
            Time::now('-' . OrderRepository::VALID_HOURS . ' hours'),
        ));
    }

    private static function usedBy(int $id, int $userId): bool
    {
        global $wpdb;

        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM %i WHERE voucher_id = %d AND user_id = %d AND status IN ('paid', 'claimed') LIMIT 1",
            Table::Orders->name(),
            $id,
            $userId,
        ));
    }
}
