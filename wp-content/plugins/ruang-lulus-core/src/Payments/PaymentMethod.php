<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

/** Midtrans membuka paket sendiri; transfer dan QRIS pribadi diperiksa oleh pengelola. */
enum PaymentMethod: string
{
    case Midtrans = 'midtrans';
    case Bank = 'transfer';
    case Qris = 'qris';

    public function label(): string
    {
        return match ($this) {
            self::Midtrans => 'Bayar otomatis (Midtrans)',
            self::Bank => 'Transfer bank ' . PaymentSettings::all()['bank_name'],
            self::Qris => 'QRIS',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Midtrans => 'QRIS, e-wallet, atau virtual account bank. Paket terbuka otomatis setelah uang masuk.'
                . (PaymentSettings::all()['midtrans_live'] ? '' : ' MODE UJI: tidak memakai uang sungguhan.'),
            self::Bank => 'Lewat ATM, mobile banking, atau internet banking.',
            self::Qris => 'Pindai dengan ShopeePay, GoPay, DANA, OVO, atau aplikasi bank.',
        };
    }
}
