<?php

/** @var array{exams: list<RuangLulus\Core\Catalog\Category>, exam: RuangLulus\Core\Catalog\Category|null, page: string} $data */

declare(strict_types=1);

use RuangLulus\Core\Front\LearningPages;

defined('ABSPATH') || exit;

if (count($data['exams']) < 2) {
    return;
}
?>
<nav class="rl-pilah" aria-label="Pilih ujian">
    <?php foreach ($data['exams'] as $item) : ?>
        <a href="<?php echo esc_url(LearningPages::url($data['page'], $item)); ?>"<?php echo $item->id === $data['exam']?->id ? ' aria-current="true"' : ''; ?>><?php echo esc_html($item->name); ?></a>
    <?php endforeach; ?>
</nav>
