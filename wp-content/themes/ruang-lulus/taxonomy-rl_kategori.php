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
$isOlympiad = rl_is_olympiad($category);
$hasExams = rl_has_exams($category);
// Bidang seperti TWK langsung menampilkan isinya, tanpa kartu untuk tiap topik.
$lessons = count($ancestors) > 1 ? rl_lessons_html($category) : '';
// Halaman ujian langsung menampilkan paketnya. Kartu hanya untuk memilih ujian, dan untuk memilih tingkat atau bidang OSN.
$groups = match (true) {
    $ancestors === [] => [[$isOlympiad ? 'Pilih jenjang' : 'Pilih ujian', $children]],
    $isOlympiad => [
        ['Pilih tingkat', array_filter($children, rl_is_olympiad_stage(...))],
        ['Pilih bidang', array_filter($children, static fn ($child): bool => ! rl_is_olympiad_stage($child))],
    ],
    default => [],
};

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
            <?php if ($ancestors !== [] && ($hasExams || $isOlympiad)) : ?>
                <nav class="rl-pilah" aria-label="Isi ruang ini">
                    <?php if (str_contains($practice, 'id="coba"')) : ?>
                        <a href="#coba" aria-current="true">Coba simulasi gratis</a>
                        <a href="#pilih-paket">Paket soal</a>
                    <?php else : ?>
                        <a href="#paket" aria-current="true">Paket soal</a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(rl_lessons_url($category)); ?>">Materi</a>
                </nav>
            <?php endif; ?>
        </div>
        <?php rl_theme_door($room); ?>
    </div>
</div>

<section class="rl-band rl-band-rapat">
    <div class="rl-w">
        <?php if ($ancestors !== []) : ?>
            <div id="paket"><?php echo $practice; ?></div>
        <?php endif; ?>

        <?php if ($ancestors !== [] && $practice === '' && $category->status !== CategoryStatus::Open) : ?>
            <div class="rl-siap">
                <h2>Latihannya sedang kami siapkan</h2>
                <p>Kami menulis soal sendiri dan mencocokkannya dengan sumber resmi sebelum terbit. Pilih ujian ini sebagai targetmu supaya kami tahu ada yang menunggu.</p>
                <a class="rl-btn" href="<?php echo esc_url(rl_url(is_user_logged_in() ? 'profil' : 'daftar')); ?>">
                    <?php echo is_user_logged_in() ? 'Atur target ujian' : 'Daftar gratis'; ?>
                </a>
            </div>
        <?php endif; ?>

        <?php if (! $isOlympiad && $ancestors !== [] && $practice === '' && $lessons === '' && $children !== []) : ?>
            <p class="rl-akan">Yang akan dibahas: <?php echo esc_html(implode(', ', array_column($children, 'name'))); ?>.</p>
        <?php endif; ?>

        <?php if ($lessons !== '') : ?>
            <h2 class="rl-judul-materi">Materi <?php echo esc_html($category->name); ?></h2>
            <?php echo $lessons; ?>
            <?php echo rl_ad_html($category); ?>
        <?php endif; ?>

        <?php foreach ($groups as [$heading, $items]) : ?>
            <?php if ($items !== []) : ?>
                <h2><?php echo esc_html($heading); ?></h2>
                <ul class="rl-kartu-ujian">
                    <?php foreach ($items as $child) : ?>
                        <?php get_template_part('template-parts/kartu-kategori', args: ['category' => $child]); ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endforeach; ?>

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
