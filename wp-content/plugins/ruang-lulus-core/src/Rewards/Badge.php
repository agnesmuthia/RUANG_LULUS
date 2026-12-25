<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

/** Lencana. Semuanya menghargai usaha dan perbaikan, tidak ada yang membandingkan siswa dengan siswa lain. */
enum Badge: string
{
    case FirstStep = 'langkah-pertama';
    case Hundred = 'seratus-soal';
    case FiveHundred = 'lima-ratus-soal';
    case TwoThousand = 'dua-ribu-soal';
    case ThreeDays = 'tiga-hari';
    case SevenDays = 'tujuh-hari';
    case ThirtyDays = 'tiga-puluh-hari';
    case FirstExam = 'simulasi-pertama';
    case TenExams = 'sepuluh-simulasi';
    case Passed = 'lewat-ambang';
    case Repaired = 'pantang-menyerah';
    case Challenger = 'penantang';

    public function label(): string
    {
        return match ($this) {
            self::FirstStep => 'Langkah pertama',
            self::Hundred => '100 soal',
            self::FiveHundred => '500 soal',
            self::TwoThousand => '2.000 soal',
            self::ThreeDays => 'Tiga hari beruntun',
            self::SevenDays => 'Sepekan penuh',
            self::ThirtyDays => 'Sebulan konsisten',
            self::FirstExam => 'Simulasi pertama',
            self::TenExams => 'Sepuluh simulasi',
            self::Passed => 'Lewat ambang',
            self::Repaired => 'Pantang menyerah',
            self::Challenger => 'Penantang',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FirstStep => 'Selesaikan satu latihan atau simulasi.',
            self::Hundred, self::FiveHundred, self::TwoThousand => "Jawab {$this->label()}.",
            self::ThreeDays, self::SevenDays, self::ThirtyDays => "Belajar {$this->goal()} hari berturut-turut.",
            self::FirstExam => 'Selesaikan satu simulasi berwaktu.',
            self::TenExams => 'Selesaikan sepuluh simulasi berwaktu.',
            self::Passed => 'Capai ambang semua subtes dalam satu simulasi.',
            self::Repaired => 'Jawab tepat 25 soal yang dulu belum tepat.',
            self::Challenger => 'Selesaikan tujuh tantangan harian.',
        };
    }

    public function goal(): int
    {
        return match ($this) {
            self::FirstStep, self::FirstExam, self::Passed => 1,
            self::Hundred => 100,
            self::FiveHundred => 500,
            self::TwoThousand => 2000,
            self::ThreeDays => 3,
            self::SevenDays, self::Challenger => 7,
            self::ThirtyDays => 30,
            self::TenExams => 10,
            self::Repaired => 25,
        };
    }

    /** Kunci angka di Badges::stats(). */
    public function stat(): string
    {
        return match ($this) {
            self::FirstStep => 'sessions',
            self::Hundred, self::FiveHundred, self::TwoThousand => 'answered',
            self::ThreeDays, self::SevenDays, self::ThirtyDays => 'streak',
            self::FirstExam, self::TenExams => 'exams',
            self::Passed => 'passed',
            self::Repaired => 'repaired',
            self::Challenger => 'challenges',
        };
    }
}
