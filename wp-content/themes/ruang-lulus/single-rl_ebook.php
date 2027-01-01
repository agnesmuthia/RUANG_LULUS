<?php

/** Halaman satu e-book. */

declare(strict_types=1);

use RuangLulus\Core\Store\Offer;

get_header();
the_post();

$ebook = rl_current_ebook();
$offer = rl_ebook_offer($ebook);
$category = $ebook->category();
$related = rl_related_ebooks($ebook);
$memberNote = Offer::memberNote($ebook);
$facts = array_filter([
    'Jenis' => $ebook->kind->label(),
    'Untuk' => $category->name ?? '',
    'Mata pelajaran' => $ebook->subject,
    'Bentuk' => $ebook->format(),
    'Tebal' => $ebook->pages > 0 ? "{$ebook->pages} halaman" : '',
]);
?>
<div class="rl-kepala rl-ebook-kepala">
    <div class="rl-w">
        <?php rl_theme_ebook_cover($ebook); ?>
        <div>
            <nav class="rl-remah" aria-label="Lokasi halaman">
                <a href="<?php echo esc_url(rl_ebooks_url()); ?>">E-book</a>
                <?php if ($category !== null) : ?>
                    <a href="<?php echo esc_url($category->url); ?>"><?php echo esc_html($category->name); ?></a>
                <?php endif; ?>
            </nav>
            <h1><?php echo esc_html($ebook->title); ?></h1>
            <?php if ($ebook->summary !== '') : ?>
                <p class="rl-lead"><?php echo esc_html($ebook->summary); ?></p>
            <?php endif; ?>
            <?php rl_theme_ebook_price($ebook); ?>
            <?php if ($memberNote !== '') : ?>
                <p class="rl-ebook-member"><?php echo esc_html(ucfirst($memberNote)); ?></p>
            <?php endif; ?>
            <p class="rl-ebook-tombol">
                <?php if ($offer->url !== '') : ?>
                    <a class="rl-btn" href="<?php echo esc_url($offer->url); ?>"<?php echo $offer->isExternal ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html($offer->label); ?></a>
                <?php endif; ?>
                <?php if ($ebook->previewUrl() !== '') : ?>
                    <a class="rl-btn garis" href="<?php echo esc_url($ebook->previewUrl()); ?>" target="_blank" rel="noopener">Baca contohnya</a>
                <?php endif; ?>
            </p>
            <?php if ($offer->note !== '') : ?>
                <p class="rl-ebook-catatan"><?php echo esc_html($offer->note); ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="rl-band rl-band-rapat">
    <div class="rl-w rl-ebook-isi">
        <div class="rl-konten">
            <?php if (! $ebook->isReadingOnly()) : ?>
                <h2>Tentang berkas ini</h2>
            <?php endif; ?>
            <?php the_content(); ?>
            <?php
            $gift = $ebook->isReadingOnly() ? rl_ebook_gift($ebook) : null;

            if ($gift !== null) :
                ?>
                <aside class="rl-hadiah">
                    <p>E-book gratis untukmu</p>
                    <h2><?php echo esc_html($gift->title); ?></h2>
                    <?php if ($gift->summary !== '') : ?>
                        <p><?php echo esc_html($gift->summary); ?></p>
                    <?php endif; ?>
                    <a class="rl-btn" href="<?php echo esc_url(rl_ebook_offer($gift)->url); ?>">Unduh gratis, tanpa daftar</a>
                </aside>
            <?php endif; ?>
            <?php echo rl_share_html($ebook->title, $ebook->url), rl_newsletter_html(); ?>
        </div>
        <aside>
            <?php if ($facts !== []) : ?>
                <dl class="rl-fakta">
                    <?php foreach ($facts as $label => $value) : ?>
                        <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($value); ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
            <?php if ($ebook->contents !== []) : ?>
                <h2>Daftar isi</h2>
                <ol>
                    <?php foreach ($ebook->contents as $chapter) : ?>
                        <li><?php echo esc_html($chapter); ?></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </aside>
    </div>
    <?php if ($related !== []) : ?>
        <section class="rl-w rl-toko rl-ebook-lain">
            <h2><?php echo $ebook->isReadingOnly() ? 'Artikel terkait' : 'Bacaan lainnya'; ?></h2>
            <?php rl_theme_ebook_grid($related); ?>
        </section>
    <?php endif; ?>
</div>
<?php
get_footer();
