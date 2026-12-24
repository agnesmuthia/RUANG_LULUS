<?php

/** Halaman satu kategori: /ruang/asn/, /ruang/asn/cpns/, dan seterusnya. */

declare(strict_types=1);

use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Support\Time;

$category = rl_current_category();
$ancestors = rl_category_ancestors($category);
$room = $ancestors[0] ?? $category;
$children = rl_category_children($category->id);
$sources = rl_category_sources($category);
$practice = rl_practice_html($category);

get_header();
?>
<div class="rl-kepala rl-kepala-ruang">
    <div class="rl-w">
        <div>
            <nav class="rl-remah" aria-label="Lokasi halaman">
                <a href="<?php echo esc_url(rl_url('ruang')); ?>">Semua ruang</a>
                <?php foreach ($ancestors as $ancestor) : ?>
                    <a href="<?php echo esc_url($ancestor->url); ?>"><?php echo esc_html($ancestor->name); ?></a>
                <?php endforeach; ?>
            </nav>
            <h1><?php echo esc_html($category->name); ?></h1>
            <?php if ($category->description !== '') : ?>
                <p class="rl-lead"><?php echo esc_html($category->description); ?></p>
            <?php endif; ?>
            <?php rl_theme_status($category); ?>
        </div>
        <?php rl_theme_door($room); ?>
    </div>
</div>

<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php if ($children !== []) : ?>
            <h2><?php echo $ancestors === [] ? 'Pilih ujian' : 'Yang akan kamu pelajari'; ?></h2>
            <ul class="rl-kartu-ujian">
                <?php foreach ($children as $child) : ?>
                    <?php get_template_part('template-parts/kartu-kategori', args: ['category' => $child]); ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php echo $practice; ?>

        <?php if ($practice === '' && $category->status !== CategoryStatus::Open) : ?>
            <div class="rl-siap">
                <h2>Latihannya sedang kami siapkan</h2>
                <p>Kami menulis soal sendiri dan mencocokkannya dengan sumber resmi sebelum terbit. Pilih ujian ini sebagai targetmu supaya kami tahu ada yang menunggu.</p>
                <a class="rl-btn" href="<?php echo esc_url(rl_url(is_user_logged_in() ? 'profil' : 'daftar')); ?>">
                    <?php echo is_user_logged_in() ? 'Atur target ujian' : 'Daftar gratis'; ?>
                </a>
            </div>
        <?php endif; ?>

        <?php if (have_posts()) : ?>
            <h2>Artikel</h2>
            <?php get_template_part('template-parts/daftar-artikel'); ?>
        <?php endif; ?>

        <?php if ($sources !== []) : ?>
            <div class="rl-sumber">
                <h2>Sumber resmi</h2>
                <p>Selalu cocokkan jadwal dan persyaratan dengan pengumuman resmi.</p>
                <ul>
                    <?php foreach ($sources as $source) : ?>
                        <li>
                            <a href="<?php echo esc_url($source->url); ?>" target="_blank" rel="noopener"><?php echo esc_html($source->name); ?></a>
                            <small>Diperiksa <?php echo esc_html(Time::show($source->checked_at, 'j F Y')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
get_footer();
