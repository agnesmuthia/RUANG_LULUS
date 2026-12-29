<?php

declare(strict_types=1);

namespace RuangLulus\Core\Marketing;

/** Kesimpulan yang dibaca pemilik situs, beserta langkah berikutnya. */
enum Verdict
{
    case Idle;
    case NoSpend;
    case TooEarly;
    case EarlyProfit;
    case Profit;
    case Loss;

    public function label(): string
    {
        return match ($this) {
            self::Idle => 'Belum berjalan',
            self::NoSpend => 'Biaya belum dicatat',
            self::TooEarly => 'Data masih sedikit',
            self::EarlyProfit => 'Untung, pembelinya masih sedikit',
            self::Profit => 'Menghasilkan uang',
            self::Loss => 'Masih rugi',
        };
    }

    public function advice(): string
    {
        return match ($this) {
            self::Idle => 'Pasang tautannya di iklanmu.',
            self::NoSpend => 'Catat biayanya supaya untung ruginya terlihat.',
            self::TooEarly => 'Tunggu sampai ada 100 pengunjung sebelum menyimpulkan.',
            self::EarlyProfit => 'Tunggu sampai ada 5 pembeli sebelum menambah anggaran.',
            self::Profit => 'Boleh ditambah anggarannya sedikit demi sedikit.',
            self::Loss => 'Kecilkan anggarannya, lalu ubah iklan atau halaman tujuannya.',
        };
    }

    /** Nama kelas CSS dan ikon. Warna tidak pernah menjadi satu-satunya tanda. */
    public function tone(): string
    {
        return match ($this) {
            self::EarlyProfit, self::Profit => 'untung',
            self::Loss => 'rugi',
            default => 'tunggu',
        };
    }

    public function icon(): string
    {
        return match ($this->tone()) {
            'untung' => 'yes-alt',
            'rugi' => 'warning',
            default => 'clock',
        };
    }
}
