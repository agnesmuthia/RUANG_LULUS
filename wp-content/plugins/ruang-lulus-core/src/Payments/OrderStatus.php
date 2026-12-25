<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Claimed = 'claimed';
    case Paid = 'paid';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu pembayaran',
            self::Claimed => 'Menunggu diperiksa',
            self::Paid => 'Lunas',
            self::Rejected => 'Pembayaran belum ditemukan',
            self::Cancelled => 'Diganti pesanan baru',
        };
    }

    /** Pemesan bisa mengabari lagi setelah ditolak, misalnya karena salah menulis nama pengirim. */
    public function canBeClaimed(): bool
    {
        return $this === self::Pending || $this === self::Rejected;
    }
}
