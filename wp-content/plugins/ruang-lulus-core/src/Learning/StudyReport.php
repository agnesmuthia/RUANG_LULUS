<?php

declare(strict_types=1);

namespace RuangLulus\Core\Learning;

use DateTimeImmutable;
use DateTimeZone;
use RuangLulus\Core\Support\Time;

/** Laporan belajar satu minggu, dari Senin sampai Minggu menurut zona waktu situs. */
final class StudyReport
{
    /** Senin pekan ini, atau sekian pekan sebelumnya. */
    public static function weekStart(int $weeksAgo = 0): DateTimeImmutable
    {
        return current_datetime()->modify('monday this week')->setTime(0, 0)->modify("-{$weeksAgo} weeks");
    }

    /**
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable, now: array{answered: int, percent: int, sessions: int}, before: array{answered: int, percent: int, sessions: int}, days: array<string, int>, exams: list<array<string, mixed>>}
     */
    public static function for(int $userId, DateTimeImmutable $start): array
    {
        $end = $start->modify('+1 week');
        [$from, $to, $earlier] = array_map(self::utc(...), [$start, $end, $start->modify('-1 week')]);
        $answered = AnswerHistory::perDay($userId, (int) ceil((time() - $start->getTimestamp()) / DAY_IN_SECONDS) + 1);
        $days = [];

        for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = $answered[$day->format('Y-m-d')] ?? 0;
        }

        $exams = [];

        foreach (Analytics::exams($userId) as $exam) {
            $latest = AnswerHistory::latest($userId, $exam->id, $to);

            // Ujian yang tidak disentuh pekan itu tidak dibahas lagi.
            if (($latest[0]->answered_at ?? '') < $from) {
                continue;
            }

            $previous = array_column(array_map(static fn (array $row): array => ['id' => $row['category']->id] + $row, Analytics::mastery(AnswerHistory::latest($userId, $exam->id, $from))), 'percent', 'id');
            $mastery = Analytics::mastery($latest);
            $topics = array_merge(...array_column($mastery, 'topics'));
            $exams[] = [
                'exam' => $exam,
                'subtests' => array_map(static fn (array $row): array => $row + ['before' => $previous[$row['category']->id] ?? null], $mastery),
                'weak' => array_slice(array_values(array_filter($topics, static fn (array $topic): bool
                    => in_array($topic['level'], [MasteryLevel::Weak, MasteryLevel::Growing], true))), 0, 3),
                'mistakes' => Analytics::mistakes(array_values(array_filter($latest, static fn (object $answer): bool => $answer->answered_at >= $from)), 3),
            ];
        }

        return [
            'start' => $start,
            'end' => $end->modify('-1 day'),
            'now' => AnswerHistory::between($userId, $from, $to),
            'before' => AnswerHistory::between($userId, $earlier, $from),
            'days' => $days,
            'exams' => $exams,
        ];
    }

    /** Kalimat pembuka laporan. Dipakai halaman dan email, jadi keduanya selalu sama. */
    public static function summary(array $report): string
    {
        ['now' => $now, 'before' => $before] = $report;
        $active = count(array_filter($report['days']));

        if ($now['answered'] === 0) {
            return 'Belum ada soal yang selesai dikerjakan di pekan ini. Sepuluh soal sudah cukup untuk memulai lagi.';
        }

        $change = $now['percent'] - $before['percent'];

        return "Kamu menyelesaikan {$now['answered']} soal dalam {$active} hari belajar, dengan rata-rata skor {$now['percent']}%." . match (true) {
            $before['answered'] < MasteryLevel::ENOUGH => '',
            $change > 0 => " Naik {$change} poin dari pekan sebelumnya.",
            $change < 0 => ' Turun ' . abs($change) . ' poin dari pekan sebelumnya. Itu wajar bila soalnya lebih sulit.',
            default => ' Sama dengan pekan sebelumnya.',
        };
    }

    /** Contoh: "14 sampai 20 Desember 2026". */
    public static function period(array $report): string
    {
        $start = self::utc($report['start']);
        $end = self::utc($report['end']);
        $sameMonth = $report['start']->format('Y-m') === $report['end']->format('Y-m');

        return Time::show($start, $sameMonth ? 'j' : 'j F') . ' sampai ' . Time::show($end, 'j F Y');
    }

    private static function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(Time::DB_FORMAT);
    }
}
