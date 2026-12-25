<?php

/**
 * Isi semua materi satu bidang dalam satu halaman, misalnya seluruh TWK. Bagian terkunci tidak ikut dikirim.
 *
 * @var array{lessons: list<WP_Post>, topics: list<RuangLulus\Core\Catalog\Category>, groups?: list<array{title: string, lessons: list<WP_Post>}>, lockLabel?: string, termId?: int} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\LessonAccess;

defined('ABSPATH') || exit;

$lock = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
// Tanpa pengelompokan, semua materi menjadi satu kelompok tanpa judul.
$groups = $data['groups'] ?? [['title' => '', 'lessons' => $data['lessons']]];
// Bila semuanya gratis, tanda di setiap materi tidak memberi tahu apa-apa.
$isMemberOnly = array_all($data['lessons'], static fn (WP_Post $lesson): bool => LessonAccess::kind($lesson) === 'member');
$isOpen = $isMemberOnly || array_all($data['lessons'], static fn (WP_Post $lesson): bool => LessonAccess::kind($lesson) === 'gratis');

// Semua materi bidang ini terkunci, misalnya SKB: cukup satu ajakan, lalu daftar isinya.
if ($isMemberOnly && array_all($data['lessons'], LessonAccess::isLocked(...))) : ?>
    <div class="rl-pelajaran">
        <div class="rl-konten"><?php echo View::render('materi-terkunci', [
            'isPartial' => false,
            'excerpt' => '',
            'count' => count($data['lessons']),
            'termId' => $data['termId'] ?? (int) (wp_get_object_terms($data['lessons'][0]->ID, CategoryTaxonomy::NAME, ['fields' => 'ids'])[0] ?? 0),
            ...(isset($data['lockLabel']) ? ['label' => $data['lockLabel']] : []),
        ]); ?></div>
        <h2 class="rl-isi-terkunci-judul">Yang akan kamu pelajari</h2>
        <?php foreach ($groups as $group) : ?>
            <?php if ($group['title'] !== '') : ?>
                <p class="rl-kelompok-kecil"><?php echo esc_html($group['title']); ?></p>
            <?php endif; ?>
        <ol class="rl-isi-terkunci">
            <?php foreach ($group['lessons'] as $lesson) : ?>
                <li id="materi-<?php echo esc_attr((string) $lesson->ID); ?>">
                    <h3><?php echo esc_html(get_the_title($lesson)); ?></h3>
                    <p><?php echo esc_html(get_the_excerpt($lesson)); ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php endforeach; ?>
    </div>
    <?php
    return;
endif;
?>
<div class="rl-pelajaran">
    <?php if (count($data['lessons']) > 2) : ?>
        <details class="rl-daftar-isi"<?php echo count($groups) > 1 ? ' open' : ''; ?>>
            <summary><?php echo esc_html(count($data['lessons']) . ' materi di halaman ini'); ?></summary>
            <?php foreach ($groups as $group) : ?>
            <?php if ($group['title'] !== '') : ?>
                <p><strong><?php echo esc_html($group['title']); ?></strong></p>
            <?php endif; ?>
            <ol>
                <?php foreach ($group['lessons'] as $lesson) : ?>
                    <li><a href="#materi-<?php echo esc_attr((string) $lesson->ID); ?>"><?php echo esc_html(get_the_title($lesson)); ?></a></li>
                <?php endforeach; ?>
            </ol>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
    <?php foreach ($groups as $group) : ?>
    <?php if ($group['title'] !== '') : ?>
        <h2 class="rl-kelompok"><?php echo esc_html($group['title']); ?></h2>
    <?php endif; ?>
    <?php foreach ($group['lessons'] as $lesson) : ?>
        <?php
        $kind = LessonAccess::kind($lesson);
        $isLocked = LessonAccess::isLocked($lesson);
        [$class, $label] = match (true) {
            $kind === 'gratis' => ['gratis', 'Gratis'],
            ! $isLocked => ['gratis', 'Terbuka untukmu'],
            $kind === 'sebagian' => ['sebagian', 'Sebagian gratis'],
            default => ['terkunci', 'Terkunci, khusus member'],
        };
        ?>
        <article id="materi-<?php echo esc_attr((string) $lesson->ID); ?>">
            <h2><?php echo esc_html(get_the_title($lesson)); ?></h2>
            <?php if (! $isOpen) : ?>
            <p class="rl-tanda is-<?php echo esc_attr($class); ?>"><?php echo $isLocked ? $lock : ''; ?><?php echo esc_html($label); ?></p>
            <?php endif; ?>
            <div class="rl-konten">
                <?php if ($isLocked && $kind === 'member') : ?>
                    <p><?php echo esc_html(get_the_excerpt($lesson)); ?></p>
                <?php else : ?>
                    <?php echo LessonAccess::html($lesson); ?>
                <?php endif; ?>
            </div>
            <?php if ($isLocked) : ?>
                <p class="rl-pelajaran-kunci"><?php echo $lock; ?><span><?php echo $kind === 'member' ? 'Materi ini untuk member.' : 'Lanjutannya untuk member.'; ?> <a href="<?php echo esc_url(Pages::url('materi') . '#rl-banding'); ?>">Lihat pilihan paket</a></span></p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php endforeach; ?>
    <?php if ($data['topics'] !== []) : ?>
        <p class="rl-pelajaran-nanti">Sedang disiapkan: <?php echo esc_html(implode(', ', array_column($data['topics'], 'name'))); ?>.</p>
    <?php endif; ?>
</div>
