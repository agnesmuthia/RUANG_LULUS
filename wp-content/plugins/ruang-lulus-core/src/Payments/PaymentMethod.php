<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

/** Hanya Midtrans yang ditawarkan. Transfer dan QRIS pribadi tinggal untuk menampilkan pesanan lama. */
enum PaymentMethod: string
{
    case Midtrans = 'midtrans';
    case Bank = 'transfer';
    case Qris = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Midtrans => 'Bayar otomatis',
            self::Bank => 'Transfer bank',
            self::Qris => 'QRIS',
        };
    }

    public function help(): string
    {
        return 'QRIS, e-wallet, atau virtual account bank. Paket terbuka otomatis setelah uang masuk.'
            . (PaymentSettings::all()['midtrans_live'] ? '' : ' MODE UJI: tidak memakai uang sungguhan.');
    }
}
