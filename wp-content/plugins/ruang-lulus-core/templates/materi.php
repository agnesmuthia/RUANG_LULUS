<?php

/**
 * Halaman Materi: pilih ujian, lalu bidang seperti TWK. Semua isi bidang itu langsung tampil.
 *
 * @var array{exams: list<RuangLulus\Core\Catalog\Category>, current: RuangLulus\Core\Catalog\Category|null, active: array{category: RuangLulus\Core\Catalog\Category, lessons: list<WP_Post>, topics: list<RuangLulus\Core\Catalog\Category>}|null, fields: list<array{category: RuangLulus\Core\Catalog\Category, lessons: list<WP_Post>, topics: list<RuangLulus\Core\Catalog\Category>}>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Ads\AdSlot;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\JobLessons;

defined('ABSPATH') || exit;

['exams' => $exams, 'current' => $current, 'active' => $active, 'fields' => $fields] = $data;
$url = static fn (string $exam, string $field = ''): string => add_query_arg(array_filter(['ujian' => $exam, 'bidang' => $field]), Pages::url('materi'));
// Bila seluruh ujian ini belum punya materi, cukup sebut nama ujiannya.
$hasAny = array_any($fields, static fn (array $group): bool => $group['lessons'] !== []);
$name = implode(' ', array_filter([$current?->name, $hasAny && $active['category']->id !== $current->id ? $active['category']->name : '']));
?>
<div class="rl-materi">
    <nav class="rl-pilah" aria-label="Ujian">
        <?php foreach ($exams as $exam) : ?>
            <a href="<?php echo esc_url($url($exam->slug)); ?>"<?php echo $exam->id === $current?->id ? ' aria-current="page"' : ''; ?>><?php echo esc_html($exam->name); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (count($fields) > 1) : ?>
        <nav class="rl-bidang" aria-label="Bidang <?php echo esc_attr($current->name); ?>">
            <?php foreach ($fields as ['category' => $field]) : ?>
                <a href="<?php echo esc_url($url($current->slug, $field->slug)); ?>"<?php echo $field->id === $active['category']->id ? ' aria-current="page"' : ''; ?>><?php echo esc_html($field->id === $current->id ? 'Pengantar' : $field->name); ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if (($active['lessons'] ?? []) === []) : ?>
        <div class="rl-siap">
            <h2>Materi <?php echo esc_html($name); ?> sedang disiapkan</h2>
            <p>Materinya disusun mengikuti kisi-kisi terbaru dan diperiksa dulu sebelum terbit. Ada topik yang ingin dibahas lebih dulu?</p>
            <a class="rl-btn" href="<?php echo esc_url(add_query_arg('perihal', 'soal', Pages::url('kontak'))); ?>">Beri tahu kami</a>
        </div>
    <?php else : ?>
        <?php $job = JobLessons::page($active['category']); ?>
        <?php echo $job === null ? View::render('materi-isi', $active) : View::render('materi-jabatan', $job); ?>
        <?php echo AdSlot::html($active['category']); ?>
    <?php endif; ?>
    <?php if ($current !== null) : ?>
        <?php
        $next = View::render('lanjut-materi', [
            'exam' => $current,
            'fields' => array_column(array_values(array_filter($fields, static fn (array $group): bool => $group['lessons'] !== [])), 'category'),
            'currentId' => $active['category']->id ?? 0,
            'url' => static fn (Category $field): string => $url($current->slug, $field->slug),
        ]);
        ?>
        <p class="rl-materi-lanjut"><?php echo $next; ?><a class="rl-btn<?php echo $next === '' ? '' : ' garis'; ?>" href="<?php echo esc_url("{$current->url}#paket"); ?>">Kerjakan paket soal <?php echo esc_html($current->name); ?></a></p>
    <?php endif; ?>
    <?php echo View::render('pilihan-paket'); ?>
</div>
