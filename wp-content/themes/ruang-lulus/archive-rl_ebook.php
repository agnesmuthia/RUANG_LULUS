<?php

/** Toko e-book: /e-book/. */

declare(strict_types=1);

$ebooks = rl_ebooks();
$groups = array_unique(array_filter(array_map(static fn ($ebook): string => $ebook->category()->name ?? '', $ebooks)));
$chosen = sanitize_text_field(wp_unslash($_GET['ujian'] ?? ''));
$chosen = in_array($chosen, $groups, true) ? $chosen : '';
$shown = $chosen === '' ? $ebooks : array_values(array_filter($ebooks, static fn ($ebook): bool => ($ebook->category()->name ?? '') === $chosen));

get_header();
rl_theme_page_header('E-book', 'Ringkasan materi dan latihan yang bisa dibaca kapan saja, tanpa layar ujian.');
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w rl-toko">
        <?php if ($ebooks === []) : ?>
            <div class="rl-siap">
                <h2>E-book pertama sedang ditulis</h2>
                <p>Sambil menunggu, semua materi di Ruang Lulus sudah bisa kamu baca langsung di situs.</p>
                <a class="rl-btn" href="<?php echo esc_url(rl_knowledge_url()); ?>">Buka materi</a>
            </div>
        <?php else : ?>
            <?php if (count($groups) > 1) : ?>
                <nav class="rl-pilah" aria-label="Pilih ujian">
                    <a href="<?php echo esc_url(rl_ebooks_url()); ?>"<?php echo $chosen === '' ? ' aria-current="page"' : ''; ?>>Semua</a>
                    <?php foreach ($groups as $group) : ?>
                        <a href="<?php echo esc_url(add_query_arg('ujian', rawurlencode($group), rl_ebooks_url())); ?>"<?php echo $group === $chosen ? ' aria-current="page"' : ''; ?>><?php echo esc_html($group); ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?php rl_theme_ebook_grid($shown, 'h2'); ?>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
