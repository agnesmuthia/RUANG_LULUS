<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;

/** Preferensi belajar siswa. */
final class Profile
{
    public const string META_TARGETS = 'rl_targets';
    public const string META_DAILY_GOAL = 'rl_daily_goal';

    public const array DAILY_GOALS = [5, 10, 20, 30, 50];
    public const int MAX_TARGETS = 3;

    private const int DEFAULT_GOAL = 10;

    /** @return list<Category> */
    public static function targets(int $userId): array
    {
        $ids = array_map(intval(...), get_user_meta($userId, self::META_TARGETS));

        return array_values(array_filter(array_map(Catalog::find(...), $ids)));
    }

    /**
     * Disimpan satu baris per target agar admin bisa menghitung ujian yang paling diminati.
     *
     * @param list<int> $ids
     */
    public static function saveTargets(int $userId, array $ids): void
    {
        $allowed = array_map(static fn (Category $exam): int => $exam->id, Catalog::exams());
        $ids = array_slice(array_values(array_unique(array_intersect($ids, $allowed))), 0, self::MAX_TARGETS);

        delete_user_meta($userId, self::META_TARGETS);

        foreach ($ids as $id) {
            add_user_meta($userId, self::META_TARGETS, $id);
        }
    }

    public static function dailyGoal(int $userId): int
    {
        return (int) get_user_meta($userId, self::META_DAILY_GOAL, true) ?: self::DEFAULT_GOAL;
    }

    public static function saveDailyGoal(int $userId, int $goal): void
    {
        if (in_array($goal, self::DAILY_GOALS, true)) {
            update_user_meta($userId, self::META_DAILY_GOAL, $goal);
        }
    }

    /** Inisial untuk avatar. Gravatar tidak dipakai karena mengirim jejak email siswa ke pihak ketiga. */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), flags: PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $letters = mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr((string) end($words), 0, 1) : '');

        return mb_strtoupper($letters);
    }
}
