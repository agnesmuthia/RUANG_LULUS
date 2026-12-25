<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

/** Latihan yang soalnya dipilihkan sistem. Latihan biasa per materi tidak memakai jenis ini. */
enum StudyKind: string
{
    case Pretest = 'pretest';
    case Saved = 'saved';
    case Mistakes = 'mistakes';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Special = 'special';

    public function label(): string
    {
        return match ($this) {
            self::Pretest => 'Tes awal',
            self::Saved => 'Ulangi soal tersimpan',
            self::Mistakes => 'Perbaiki soal yang belum tepat',
            self::Daily => 'Tantangan harian',
            self::Weekly => 'Tantangan mingguan',
            self::Special => 'Tantangan khusus Pro',
        };
    }

    /** Tantangan tidak memotong kuota latihan harian akun gratis. */
    public function isChallenge(): bool
    {
        return in_array($this, self::challenges(), true);
    }

    /** @return list<self> */
    public static function challenges(): array
    {
        return [self::Daily, self::Weekly, self::Special];
    }
}
