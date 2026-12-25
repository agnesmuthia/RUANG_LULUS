<?php

declare(strict_types=1);

namespace RuangLulus\Core\Rewards;

use RuangLulus\Core\Exams\ExamError;

/** Avatar satwa Indonesia. Siswa tidak mengunggah foto, jadi wajahnya tidak pernah tampil di papan peringkat. */
final class Avatar
{
    public const string META = 'rl_avatar';

    private const string DEFAULT = 'burung-hantu';

    /** Kode file di assets/avatar, nama, dan level pembukanya. */
    private const array LIST = [
        'burung-hantu' => ['Burung hantu', 1],
        'kucing' => ['Kucing', 1],
        'penyu' => ['Penyu', 1],
        'gajah' => ['Gajah', 1],
        'orangutan' => ['Orangutan', 1],
        'lumba-lumba' => ['Lumba-lumba', 1],
        'kancil' => ['Kancil', 3],
        'komodo' => ['Komodo', 4],
        'badak' => ['Badak', 5],
        'harimau' => ['Harimau', 7],
        'elang' => ['Elang', 9],
        'cenderawasih' => ['Cenderawasih', 12],
    ];

    public static function of(int $userId): string
    {
        $slug = (string) get_user_meta($userId, self::META, true);

        return isset(self::LIST[$slug]) ? $slug : self::DEFAULT;
    }

    public static function choose(int $userId, string $slug): void
    {
        [$name, $level] = self::LIST[$slug] ?? throw new ExamError('Avatar ini tidak ditemukan.');

        if (Experience::level(Experience::total($userId))['level'] < $level) {
            throw new ExamError("Avatar {$name} terbuka di level {$level}.");
        }

        update_user_meta($userId, self::META, $slug);
    }

    /** @return list<array{slug: string, name: string, level: int}> */
    public static function all(): array
    {
        return array_map(
            static fn (string $slug, array $row): array => ['slug' => $slug, 'name' => $row[0], 'level' => $row[1]],
            array_keys(self::LIST),
            self::LIST,
        );
    }

    public static function url(string $slug): string
    {
        return plugins_url("assets/avatar/{$slug}.svg", RL_CORE_FILE);
    }
}
