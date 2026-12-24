<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/** Klasifikasi pedagogis buatan tim, bukan tingkat kesulitan resmi dari penyelenggara ujian. */
enum Level: string
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case Expert = 'expert';

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Pemula',
            self::Intermediate => 'Menengah',
            self::Advanced => 'Lanjutan',
            self::Expert => 'Ahli',
        };
    }
}
