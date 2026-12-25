<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/** Batas akun gratis. Angkanya diatur admin di RUANG LULUS > Pengaturan. */
final class FreePlan
{
    /** @return list<Level> */
    public static function levels(Tier $tier): array
    {
        return $tier === Tier::Free ? [Level::Beginner, Level::Intermediate] : Level::cases();
    }

    /** @return int|null Sisa soal latihan hari ini, atau null bila tidak dibatasi. */
    public static function practiceLeft(int $userId, Tier $tier): ?int
    {
        if (self::isUnlimited($userId, $tier)) {
            return null;
        }

        global $wpdb;

        $exempt = array_column(StudyKind::challenges(), 'value');
        $marks = implode(',', array_fill(0, count($exempt), '%s'));
        $used = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND t.exam_id IS NULL AND a.answered_at >= %s AND t.kind NOT IN ({$marks})",
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
            Time::startOfToday(),
            ...$exempt,
        ));

        return max(0, Settings::get('free_daily_questions') - $used);
    }

    /** @return int|null Sisa simulasi dalam tujuh hari terakhir, atau null bila tidak dibatasi. */
    public static function simulationsLeft(int $userId, Tier $tier): ?int
    {
        if (self::isUnlimited($userId, $tier)) {
            return null;
        }

        global $wpdb;

        $used = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE user_id = %d AND exam_id IS NOT NULL AND is_preview = 0 AND started_at > %s',
            Table::Attempts->name(),
            $userId,
            Time::now('-7 days'),
        ));

        return max(0, Settings::get('free_weekly_simulations') - $used);
    }

    /** Tim memeriksa soal berulang kali, jadi batas akun gratis tidak berlaku untuk mereka. */
    private static function isUnlimited(int $userId, Tier $tier): bool
    {
        return $tier !== Tier::Free || user_can($userId, Capability::ManageQuestions->value);
    }

    public static function showsExplanations(Tier $tier): bool
    {
        return $tier !== Tier::Free || Settings::get('free_full_explanations');
    }
}
