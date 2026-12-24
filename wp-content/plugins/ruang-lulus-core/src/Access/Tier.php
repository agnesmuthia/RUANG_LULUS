<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

/** Tingkat membership. Angka lebih besar mencakup hak tingkat di bawahnya. */
enum Tier: int
{
    case Free = 0;
    case Premium = 1;
    case Pro = 2;

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free Member',
            self::Premium => 'Premium Member',
            self::Pro => 'Pro Member',
        };
    }

    /** Premium berlaku untuk satu ujian, Pro untuk semuanya. */
    public function coversAllExams(): bool
    {
        return $this === self::Pro;
    }

    public function covers(self $required): bool
    {
        return $this->value >= $required->value;
    }
}
