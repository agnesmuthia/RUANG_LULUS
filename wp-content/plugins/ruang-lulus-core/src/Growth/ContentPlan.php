<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use DateTimeImmutable;

/** Kalender 90 hari: satu artikel per minggu, lalu dibagikan ke saluran yang berbeda setiap harinya. */
final class ContentPlan
{
    public const int DAYS = 90;

    private const string OPTION = 'rl_content_plan';

    /** Dipakai bila belum ada ujian yang soalnya terbit. */
    private const array TOPICS = ['latihan soal CPNS', 'contoh soal TKA', 'simulasi UTBK-SNBT', 'latihan IELTS'];

    /** @return array{start: string, done: list<int>}|null */
    public static function read(): ?array
    {
        return get_option(self::OPTION) ?: null;
    }

    public static function start(): void
    {
        update_option(self::OPTION, ['start' => current_datetime()->format('Y-m-d'), 'done' => []], false);
    }

    public static function tick(int $day, bool $isDone): void
    {
        $plan = self::read();

        if ($plan === null || $day < 1 || $day > self::DAYS) {
            return;
        }

        $done = array_values(array_diff($plan['done'], [$day]));
        update_option(self::OPTION, ['start' => $plan['start'], 'done' => $isDone ? [...$done, $day] : $done], false);
    }

    /** @return list<string> Kata kunci yang diutamakan: yang halamannya sudah berisi. */
    public static function topics(): array
    {
        $phrases = [];

        foreach (Keywords::ready() as $group) {
            array_push($phrases, ...array_column($group['links'], 'phrase'));
        }

        return $phrases === [] ? self::TOPICS : $phrases;
    }

    /** @return list<array{day: int, date: DateTimeImmutable, week: int, topic: string, task: string, isArticle: bool}> */
    public static function days(string $start): array
    {
        $topics = self::topics();
        $first = new DateTimeImmutable($start, wp_timezone());
        $days = [];

        for ($day = 1; $day <= self::DAYS; $day++) {
            $week = intdiv($day - 1, 7) + 1;
            $topic = $topics[($week - 1) % count($topics)];
            $step = ($day - 1) % 7;
            $task = match ($step) {
                0 => "Tulis dan terbitkan artikel dengan kata kunci \"{$topic}\"",
                1 => 'Bagikan artikel minggu ini ke status dan grup WhatsApp',
                2 => "Unggah gambar di Instagram: satu soal contoh tentang {$topic}, jawabannya lewat tautan di bio",
                3 => "Rekam video TikTok 30 detik: cara mengerjakan satu soal {$topic}",
                4 => 'Bagikan artikelnya ke halaman atau grup Facebook yang mengizinkan',
                5 => "Tulis utas di Threads dan X: tiga tips {$topic}",
                default => $week % 2 === 0
                    ? 'Kirim newsletter berisi artikel dua minggu terakhir'
                    : 'Lihat saluran mana yang membawa pengunjung, lalu balas komentar dan pertanyaan',
            };

            $days[] = ['day' => $day, 'date' => $first->modify('+' . ($day - 1) . ' days'), 'week' => $week, 'topic' => $topic, 'task' => $task, 'isArticle' => $step === 0];
        }

        return $days;
    }
}
