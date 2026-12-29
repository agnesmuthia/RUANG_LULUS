<?php

declare(strict_types=1);

namespace RuangLulus\Core\Marketing;

/** Hasil satu iklan, atau gabungan beberapa iklan, dalam satu rentang waktu. */
final readonly class CampaignResult
{
    /** Di bawah jumlah pengunjung ini, belum adanya pembeli belum berarti apa-apa. */
    private const int ENOUGH_VISITS = 100;
    private const int ENOUGH_ORDERS = 5;

    public function __construct(
        public int $spend = 0,
        public int $visits = 0,
        public int $signups = 0,
        public int $orders = 0,
        public int $revenue = 0,
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self((int) $row->spend, (int) $row->visits, (int) $row->signups, (int) $row->orders, (int) $row->revenue);
    }

    /** @param list<self> $results */
    public static function total(array $results): self
    {
        $sum = static fn (string $field): int => array_sum(array_map(static fn (self $result): int => $result->$field, $results));

        return new self($sum('spend'), $sum('visits'), $sum('signups'), $sum('orders'), $sum('revenue'));
    }

    /** Uang masuk dikurangi biaya iklan. */
    public function profit(): int
    {
        return $this->revenue - $this->spend;
    }

    /** Dalam persen. Null bila biayanya belum dicatat. */
    public function roi(): ?float
    {
        return $this->spend === 0 ? null : $this->profit() / $this->spend * 100;
    }

    /** Biaya untuk mendatangkan satu pengunjung. */
    public function costPerVisit(): ?float
    {
        return $this->visits === 0 || $this->spend === 0 ? null : $this->spend / $this->visits;
    }

    public function costPerOrder(): ?float
    {
        return $this->orders === 0 || $this->spend === 0 ? null : $this->spend / $this->orders;
    }

    public function verdict(): Verdict
    {
        return match (true) {
            $this->spend === 0 && $this->visits === 0 && $this->orders === 0 => Verdict::Idle,
            $this->spend === 0 => Verdict::NoSpend,
            $this->profit() > 0 => $this->orders < self::ENOUGH_ORDERS ? Verdict::EarlyProfit : Verdict::Profit,
            $this->visits < self::ENOUGH_VISITS => Verdict::TooEarly,
            default => Verdict::Loss,
        };
    }
}
