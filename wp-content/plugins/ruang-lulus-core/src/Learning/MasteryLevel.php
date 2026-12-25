<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

/** Penguasaan satu materi menurut jawaban terakhir siswa. Batasnya buatan kami, bukan ukuran resmi penyelenggara ujian. */
enum MasteryLevel: string
{
    case Strong = 'kuat';
    case Growing = 'tumbuh';
    case Weak = 'lemah';
    case Unknown = 'belum';

    /** Di bawah jumlah ini, satu dua jawaban bisa mengubah kesimpulannya. */
    public const int ENOUGH = 5;

    public const int STRONG_PERCENT = 80;

    public static function of(int $percent, int $answered): self
    {
        return match (true) {
            $answered < self::ENOUGH => self::Unknown,
            $percent >= self::STRONG_PERCENT => self::Strong,
            $percent >= 50 => self::Growing,
            default => self::Weak,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Strong => 'Sudah dikuasai',
            self::Growing => 'Hampir dikuasai',
            self::Weak => 'Perlu diperkuat',
            self::Unknown => 'Belum cukup data',
        };
    }
}
