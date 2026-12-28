<?php

/**
 * Materi SKB satu jabatan: pilihan bagian dan mata pelajaran, lalu isi bagian yang dipilih.
 *
 * @var array{category: RuangLulus\Core\Catalog\Category, job: RuangLulus\Core\Catalog\Category, total: int, choices: list<array{category: RuangLulus\Core\Catalog\Category, count: int, packages: int}>, selectedId: int, lessons: list<WP_Post>, groups: list<array{title: string, lessons: list<WP_Post>}>, topics: list<RuangLulus\Core\Catalog\Category>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;

defined('ABSPATH') || exit;

['category' => $category, 'job' => $job, 'total' => $total, 'choices' => $choices, 'selectedId' => $selectedId] = $data;
$jobs = Catalog::childrenOf($job->parentId);
$ready = array_filter($choices, static fn (array $choice): bool => $choice['count'] + $choice['packages'] > 0);
$coming = array_filter($choices, static fn (array $choice): bool => $choice['count'] + $choice['packages'] === 0);
$general = $choices[0]['category']->id ?? 0;
?>
<div class="rl-jabatan">
    <?php if (count($jobs) > 1) : ?>
        <nav class="rl-pilah" aria-label="Jabatan">
            <?php foreach ($jobs as $item) : ?>
                <a href="<?php echo esc_url("{$item->url}#materi"); ?>"<?php echo $item->id === $job->id ? ' aria-current="true"' : ''; ?>><?php echo esc_html($item->name); ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if ($choices !== []) : ?>
    <nav aria-label="Materi SKB <?php echo esc_attr($job->name); ?>">
        <ul>
            <li><a href="<?php echo esc_url("{$job->url}#materi"); ?>"<?php echo $selectedId === $job->id ? ' aria-current="page"' : ''; ?>><strong>Pengantar</strong><span>Mulai dari sini</span></a></li>
            <?php foreach ($ready as ['category' => $item, 'count' => $count, 'packages' => $packages]) : ?>
                <li><a href="<?php echo esc_url("{$item->url}#materi"); ?>"<?php echo $selectedId === $item->id ? ' aria-current="page"' : ''; ?>><strong><?php echo esc_html($item->name); ?></strong><span><?php echo esc_html(implode(', ', array_filter([
                    $count > 0 ? "{$count} materi" . ($item->id === $general ? ' untuk semua ' . mb_strtolower($job->name) : '') : '',
                    $packages > 0 ? "{$packages} paket soal" : '',
                ]))); ?></span></a></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($coming !== []) : ?>
            <p><strong>Mata pelajaran yang sedang disiapkan:</strong> <?php echo esc_html(implode(', ', array_map(static fn (array $choice): string => $choice['category']->name, $coming))); ?>.</p>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php if ($data['lessons'] === []) : ?>
        <div class="rl-siap">
            <h2><?php echo esc_html(match (true) {
                $choices === [] => "Materi SKB {$job->name}",
                $selectedId === $job->id => "Pengantar SKB {$job->name}",
                default => "Materi {$category->name}",
            }); ?> sedang disiapkan</h2>
            <p>Materinya disusun mengikuti materi pokok resmi dan diperiksa dulu sebelum terbit.<?php echo $choices === [] ? '' : ' Sementara itu, pilih bagian yang sudah tersedia di atas.'; ?></p>
            <a class="rl-btn" href="<?php echo esc_url(add_query_arg('perihal', 'soal', Pages::url('kontak'))); ?>">Beri tahu kami kebutuhanmu</a>
        </div>
    <?php else : ?>
        <?php echo View::render('materi-isi', [
            'lessons' => $data['lessons'],
            'topics' => $data['topics'],
            'groups' => $data['groups'],
            'lockLabel' => "{$total} materi SKB {$job->name}",
            'termId' => $category->id,
        ]); ?>
    <?php endif; ?>
</div>
