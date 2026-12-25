<?php

declare(strict_types=1);

namespace RuangLulus\Core\Contact;

/** Perihal pesan yang dikirim lewat halaman Hubungi kami. */
enum MessageKind: string
{
    case Question = 'soal';
    case Correction = 'koreksi';
    case Complaint = 'keluhan';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Question => 'Permintaan contoh soal',
            self::Correction => 'Laporan soal keliru',
            self::Complaint => 'Keluhan',
            self::Other => 'Pertanyaan atau saran',
        };
    }

    /** Teks pilihan di formulir. */
    public function choice(): string
    {
        return match ($this) {
            self::Question => 'Minta contoh soal',
            self::Correction => 'Melaporkan soal keliru',
            self::Complaint => 'Menyampaikan keluhan',
            self::Other => 'Bertanya atau memberi saran',
        };
    }
}
