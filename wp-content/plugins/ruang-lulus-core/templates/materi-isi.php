<?php

/**
 * Isi semua materi satu bidang dalam satu halaman, misalnya seluruh TWK. Bagian terkunci tidak ikut dikirim.
 *
 * @var array{lessons: list<WP_Post>, topics: list<RuangLulus\Core\Catalog\Category>} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Support\Settings;

defined('ABSPATH') || exit;

$lock = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
// Bila semuanya gratis, tanda di setiap materi tidak memberi tahu apa-apa.
$isOpen = (bool) Settings::get('lessons_open');
?>
<div class="rl-pelajaran">
    <?php if (count($data['lessons']) > 2) : ?>
        <details class="rl-daftar-isi">
            <summary><?php echo esc_html(count($data['lessons']) . ' materi di halaman ini'); ?></summary>
            <ol>
                <?php foreach ($data['lessons'] as $lesson) : ?>
                    <li><a href="#materi-<?php echo esc_attr((string) $lesson->ID); ?>"><?php echo esc_html(get_the_title($lesson)); ?></a></li>
                <?php endforeach; ?>
            </ol>
        </details>
    <?php endif; ?>
    <?php foreach ($data['lessons'] as $lesson) : ?>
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
    <?php if ($data['topics'] !== []) : ?>
        <p class="rl-pelajaran-nanti">Sedang disiapkan: <?php echo esc_html(implode(', ', array_column($data['topics'], 'name'))); ?>.</p>
    <?php endif; ?>
</div>
