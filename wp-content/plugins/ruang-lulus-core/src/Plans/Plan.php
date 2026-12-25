<?php

declare(strict_types=1);

namespace RuangLulus\Core\Plans;

use RuangLulus\Core\Access\Tier;

/** Satu pilihan langganan, misalnya Premium bulanan. */
final readonly class Plan
{
    public function __construct(
        public int $id,
        public string $name,
        public Tier $tier,
        public int $days,
        public int $price,
        public ?int $salePrice,
        public bool $isActive,
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self(
            (int) $row->id,
            $row->name,
            Tier::from((int) $row->tier),
            (int) $row->duration_days,
            (int) $row->price,
            $row->sale_price === null ? null : (int) $row->sale_price,
            (bool) $row->is_active,
        );
    }

    /** Harga yang dibayar, sesudah diskon bila ada. */
    public function due(): int
    {
        return $this->salePrice ?? $this->price;
    }

    public function period(): string
    {
        return match ($this->days) {
            30 => 'per bulan',
            365 => 'per tahun',
            default => "untuk {$this->days} hari",
        };
    }

    public function duration(): string
    {
        return self::durationOf($this->days);
    }

    public static function durationOf(int $days): string
    {
        return match ($days) {
            30 => '1 bulan',
            365 => '12 bulan',
            default => "{$days} hari",
        };
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }
}
