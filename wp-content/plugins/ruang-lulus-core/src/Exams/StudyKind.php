<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

/** Latihan yang soalnya dipilihkan sistem. Latihan biasa per materi tidak memakai jenis ini. */
enum StudyKind: string
{
    case Pretest = 'pretest';
    case Saved = 'saved';
    case Mistakes = 'mistakes';

    public function label(): string
    {
        return match ($this) {
            self::Pretest => 'Tes awal',
            self::Saved => 'Ulangi soal tersimpan',
            self::Mistakes => 'Perbaiki soal yang belum tepat',
        };
    }
}
