<?php

/** Daftar tautan panduan dan materi SKD CPNS. Halaman yang sedang dibuka tidak ikut. */

declare(strict_types=1);

use RuangLulus\Core\Guide\CivilGuide;
use RuangLulus\Core\Knowledge\Lessons;

defined('ABSPATH') || exit;

$fields = array_filter(array_map(CivilGuide::field(...), array_keys(CivilGuide::facts()['sections'])), static fn ($field): bool => $field !== null && Lessons::exist($field));
$links = CivilGuide::links() + array_combine(array_map(static fn ($field): string => "Materi {$field->name}", $fields), array_column($fields, 'url'));
?>
<ul class="rl-tautan-panduan">
    <?php foreach (array_diff($links, [is_page() ? get_permalink() : '']) as $name => $url) : ?>
        <li><a href="<?php echo esc_url($url); ?>"><?php echo esc_html("{$name} CPNS"); ?></a></li>
    <?php endforeach; ?>
</ul>
