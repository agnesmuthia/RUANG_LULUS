<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

/** Cara bayar yang diperiksa sendiri oleh pengelola. */
enum PaymentMethod: string
{
    case Bank = 'transfer';
    case Qris = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Transfer bank ' . PaymentSettings::all()['bank_name'],
            self::Qris => 'QRIS',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Bank => 'Lewat ATM, mobile banking, atau internet banking.',
            self::Qris => 'Pindai dengan ShopeePay, GoPay, DANA, OVO, atau aplikasi bank.',
        };
    }
}
