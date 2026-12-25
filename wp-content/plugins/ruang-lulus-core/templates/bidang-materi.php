<?php

/**
 * Pilihan bidang materi satu ujian, misalnya Pengantar, TWK, TIU, dan TKP. Setiap pilihan membuka halaman bidang itu.
 *
 * @var array{exam: RuangLulus\Core\Catalog\Category, fields: list<RuangLulus\Core\Catalog\Category>, currentId: int} $data
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

['exam' => $exam, 'fields' => $fields, 'currentId' => $currentId] = $data;
?>
<nav class="rl-bidang" aria-label="Materi <?php echo esc_attr($exam->name); ?>">
    <?php foreach ($fields as $field) : ?>
        <a href="<?php echo esc_url("{$field->url}#materi"); ?>"<?php echo $field->id === $currentId ? ' aria-current="page"' : ''; ?>><?php echo esc_html($field->id === $exam->id ? 'Pengantar' : $field->name); ?></a>
    <?php endforeach; ?>
</nav>
