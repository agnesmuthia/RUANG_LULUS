<?php

declare(strict_types=1);

namespace RuangLulus\Core\Sources;

final class SourceSeeder
{
    private const string OPTION = 'rl_sources_seeded';

    public static function run(): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        $categories = (array) get_option('rl_seeded_categories', []);

        foreach (require RL_CORE_DIR . '/data/sumber.php' as [$key, $name, $url]) {
            SourceRepository::save([
                'term_id' => $categories[$key] ?? 0,
                'name' => $name,
                'url' => $url,
                'note' => '',
            ]);
        }

        update_option(self::OPTION, 1, false);
    }
}
