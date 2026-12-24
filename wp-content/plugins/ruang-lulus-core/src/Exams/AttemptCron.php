<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

/** Setiap jam menilai sesi yang waktunya habis tetapi tidak pernah dikirim siswa. */
final class AttemptCron
{
    private const string HOOK = 'rl_finish_attempts';

    public static function register(): void
    {
        add_action(self::HOOK, static fn () => AttemptService::finishOverdue());
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }
}
