<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Learning\QuestionPool;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Support\Time;

/** Tantangan harian, mingguan, dan khusus Pro. Soalnya tetap selama satu periode, dan bisa dikerjakan satu kali. */
final class Challenge
{
    /** @return array{size: int, bonus: int, tier: Tier} */
    public static function rule(StudyKind $kind): array
    {
        return match ($kind) {
            StudyKind::Daily => ['size' => 5, 'bonus' => 20, 'tier' => Tier::Free],
            StudyKind::Weekly => ['size' => 20, 'bonus' => 60, 'tier' => Tier::Free],
            StudyKind::Special => ['size' => 10, 'bonus' => 60, 'tier' => Tier::Pro],
        };
    }

    public static function bonus(?StudyKind $kind): int
    {
        return $kind?->isChallenge() ? self::rule($kind)['bonus'] : 0;
    }

    public static function start(int $userId, StudyKind $kind, Category $exam): int
    {
        $kind->isChallenge() || throw new ExamError('Tantangan ini tidak ditemukan.');
        ['size' => $size, 'tier' => $required] = self::rule($kind);
        MembershipAccess::can($userId, $exam->id, $required) || throw new ExamError("Tantangan ini tersedia untuk {$required->label()}.");

        return AttemptService::startSet($userId, $kind, $exam->id, $size, static function (int $size) use ($userId, $kind, $exam): array {
            // Diperiksa di dalam kunci sesi, jadi dua klik bersamaan tetap menghasilkan satu tantangan.
            if (self::attempt($userId, $kind, $exam->id) !== null) {
                throw new ExamError('Tantangan ini sudah kamu selesaikan. Yang baru menyusul di periode berikutnya.');
            }

            return self::questions($userId, $kind, $exam->id, $size);
        });
    }

    /**
     * Keadaan semua tantangan satu ujian untuk siswa ini.
     *
     * @return list<array{kind: StudyKind, size: int, bonus: int, tier: Tier, isOpen: bool, attempt: object|null, points: int}>
     */
    public static function for(int $userId, Category $exam): array
    {
        $list = [];

        foreach (StudyKind::challenges() as $kind) {
            $rule = self::rule($kind);
            $attempt = self::attempt($userId, $kind, $exam->id);
            $size = count(self::questions($userId, $kind, $exam->id, $rule['size']));

            if ($size > 0 || $attempt !== null) {
                $list[] = [
                    'kind' => $kind,
                    'isOpen' => MembershipAccess::can($userId, $exam->id, $rule['tier']),
                    'attempt' => $attempt,
                    'points' => $attempt === null ? 0 : Experience::ofAttempt((int) $attempt->id),
                    'size' => $size,
                ] + $rule;
            }
        }

        return $list;
    }

    /** Pengerjaan pada periode ini, atau yang masih berjalan dari periode sebelumnya. */
    private static function attempt(int $userId, StudyKind $kind, int $examId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, submitted_at FROM %i WHERE user_id = %d AND kind = %s AND term_id = %d AND exam_id IS NULL
             AND (status = 'running' OR started_at >= %s) ORDER BY status = 'running' DESC, id DESC LIMIT 1",
            Table::Attempts->name(),
            $userId,
            $kind->value,
            $examId,
            self::periodStart($kind),
        ));
    }

    /** @return list<int> Soal yang sama untuk semua siswa di tingkat langganan yang sama. */
    private static function questions(int $userId, StudyKind $kind, int $examId, int $size): array
    {
        $levels = $kind === StudyKind::Special ? [Level::Advanced, Level::Expert] : FreePlan::levels(MembershipAccess::tierFor($userId, $examId));

        return QuestionPool::spread($userId, $examId, $size, $levels, $kind->value . self::periodStart($kind));
    }

    private static function periodStart(StudyKind $kind): string
    {
        return $kind === StudyKind::Daily ? Time::startOfToday() : Time::startOfWeek();
    }
}
