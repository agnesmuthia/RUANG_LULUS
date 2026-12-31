<?php

/** Rak E-book: /e-book/, dipisah per ujian, dengan pilihan jenis (e-book, RPP, artikel). */

declare(strict_types=1);

use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookKind;
use RuangLulus\Core\Store\Shelf;

$shelves = Shelf::all();
$shelf = sanitize_key(wp_unslash($_GET['rak'] ?? ''));
$shelf = isset($shelves[$shelf]) ? $shelf : '';
$kind = EbookKind::tryFrom(sanitize_key(wp_unslash($_GET['jenis'] ?? '')));
$all = rl_ebooks();
$shown = array_filter($all, static fn (Ebook $ebook): bool => ($kind === null || $ebook->kind === $kind) && ($shelf === '' || Shelf::of($ebook) === $shelf));
$groups = [];

foreach ($shown as $ebook) {
    $groups[Shelf::of($ebook)][] = $ebook;
}

$link = static fn (string $rak, ?EbookKind $jenis): string
    => add_query_arg(array_filter(['rak' => $rak, 'jenis' => $jenis?->value]), rl_ebooks_url());
$current = static fn (bool $isCurrent): string => $isCurrent ? ' aria-current="page"' : '';

get_header();
rl_theme_page_header('E-book', 'E-book, RPP, dan artikel untuk setiap ujian. Yang bertanda gratis bisa diunduh setelah daftar sebagai member.');
?>
<section class="rl-band rl-band-rapat">
    <div class="rl-w rl-toko">
        <nav class="rl-pilah" aria-label="Pilih ujian">
            <a href="<?php echo esc_url($link('', $kind)); ?>"<?php echo $current($shelf === ''); ?>>Semua ujian</a>
            <?php foreach ($shelves as $key => $name) : ?>
                <a href="<?php echo esc_url($link($key, $kind)); ?>"<?php echo $current($shelf === $key); ?>><?php echo esc_html($name); ?></a>
            <?php endforeach; ?>
        </nav>
        <nav class="rl-pilah" aria-label="Pilih jenis">
            <a href="<?php echo esc_url($link($shelf, null)); ?>"<?php echo $current($kind === null); ?>>Semua jenis</a>
            <?php foreach (EbookKind::cases() as $case) : ?>
                <a href="<?php echo esc_url($link($shelf, $case)); ?>"<?php echo $current($kind === $case); ?>><?php echo esc_html($case->label()); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (! is_user_logged_in()) : ?>
            <p><a class="rl-btn" href="<?php echo esc_url(rl_url('daftar')); ?>">Daftar jadi member gratis</a></p>
        <?php endif; ?>
        <?php if ($groups === []) : ?>
            <div class="rl-siap">
                <h2>Belum ada isi di rak ini</h2>
                <p>Sambil menunggu, semua materi di Ruang Lulus sudah bisa kamu baca langsung di situs.</p>
                <a class="rl-btn" href="<?php echo esc_url(rl_knowledge_url()); ?>">Buka materi</a>
            </div>
        <?php endif; ?>
        <?php foreach (array_intersect_key($shelves, $groups) as $key => $name) : ?>
            <h2 class="rl-rak-judul"><?php echo esc_html($name); ?></h2>
            <?php rl_theme_ebook_grid($groups[$key]); ?>
        <?php endforeach; ?>
    </div>
</section>
<?php
get_footer();
