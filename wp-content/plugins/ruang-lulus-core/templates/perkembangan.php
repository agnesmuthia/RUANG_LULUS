<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Learning\MasteryLevel;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

[
    'exams' => $exams, 'exam' => $exam, 'answered' => $answered, 'percent' => $percent, 'streak' => $streak, 'days' => $days,
    'mastery' => $mastery, 'mistakes' => $mistakes, 'pace' => $pace, 'isPremium' => $isPremium, 'practice' => $practice,
] = $data;

$today = current_datetime();
$calendar = [];

for ($ago = 13; $ago >= 0; --$ago) {
    $day = $today->modify("-{$ago} days");
    $calendar[] = [$day, $days[$day->format('Y-m-d')] ?? 0];
}

$most = max(1, ...array_column($calendar, 1));
$active = count(array_filter(array_column($calendar, 1)));
$seconds = static fn (int $value): string => $value < 60 ? "{$value} detik" : intdiv($value, 60) . ' menit' . ($value % 60 > 0 ? ' ' . $value % 60 . ' detik' : '');
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'perkembangan']); ?>
    <?php View::alert(); ?>
    <?php echo View::render('pilih-ujian', compact('exams', 'exam') + ['page' => 'perkembangan']); ?>

    <?php if ($answered === 0) : ?>
        <div class="rl-siap">
            <h2>Kerjakan latihan pertamamu dulu</h2>
            <p>Setelah itu, halaman ini menunjukkan subtes mana yang sudah kuat dan mana yang perlu waktu lebih.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url('simulasi')); ?>">Pilih latihan</a>
        </div>
    <?php else : ?>
        <div class="rl-belajar-dua">
            <section class="rl-kotak rl-kotak-utama">
                <h2><?php echo esc_html($exam->name); ?></h2>
                <dl class="rl-angka">
                    <div><dt>Soal berbeda</dt><dd><?php echo esc_html(number_format_i18n($answered)); ?></dd></div>
                    <div><dt>Rata-rata skor</dt><dd><?php echo esc_html("{$percent}%"); ?></dd></div>
                </dl>
                <p>Yang dihitung adalah jawaban terakhirmu untuk setiap soal, jadi kesalahan yang sudah kamu perbaiki tidak menurunkan angkanya.</p>
            </section>
            <section class="rl-kotak">
                <h2><?php echo esc_html($streak > 0 ? "{$streak} hari berturut-turut" : 'Mulai lagi hari ini'); ?></h2>
                <ol class="rl-hari" aria-label="Soal yang dijawab dalam 14 hari terakhir">
                    <?php foreach ($calendar as [$day, $count]) : ?>
                        <li style="--n:<?php echo esc_attr((string) round($count / $most * 100)); ?>"<?php echo $count === 0 ? ' class="is-kosong"' : ''; ?>>
                            <span class="rl-sr"><?php echo esc_html(Time::show($day->setTimezone(new DateTimeZone('UTC'))->format(Time::DB_FORMAT), 'j F') . ": {$count} soal"); ?></span>
                            <small aria-hidden="true"><?php echo esc_html($day->format('j')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p><?php echo esc_html("Belajar {$active} dari 14 hari terakhir, di semua ujian."); ?></p>
            </section>
        </div>

        <section class="rl-belajar-bagian">
            <h2>Penguasaan per subtes</h2>
            <ul class="rl-kuasa">
                <?php foreach ($mastery as $row) : ?>
                    <li>
                        <div class="rl-kuasa-kepala is-<?php echo esc_attr($row['level']->value); ?>" style="--n:<?php echo esc_attr((string) $row['percent']); ?>%">
                            <h3><?php echo esc_html($row['category']->name); ?></h3>
                            <strong><?php echo esc_html("{$row['percent']}%"); ?></strong>
                            <span><?php echo esc_html("{$row['level']->label()}, {$row['answered']} soal"); ?></span>
                        </div>
                        <?php foreach ($row['topics'] as $topic) : ?>
                            <?php if ($topic['category']->id !== $row['category']->id) : ?>
                                <div class="rl-kuasa-materi is-<?php echo esc_attr($topic['level']->value); ?>">
                                    <span><?php echo esc_html($topic['category']->name); ?></span>
                                    <strong><?php echo $topic['level'] === MasteryLevel::Unknown ? '' : esc_html("{$topic['percent']}%"); ?></strong>
                                    <small><?php echo esc_html("{$topic['level']->label()}, {$topic['answered']} soal"); ?></small>
                                    <?php if ($topic['level'] !== MasteryLevel::Strong && in_array($topic['category']->id, $practice, true)) : ?>
                                        <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                                            <?php View::action('mulai_latihan'); ?>
                                            <input type="hidden" name="materi" value="<?php echo esc_attr((string) $topic['category']->id); ?>">
                                            <button class="rl-btn garis" aria-label="<?php echo esc_attr("Latihan {$topic['category']->name}"); ?>">Latihan</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="rl-catatan"><?php echo esc_html('Dikuasai berarti rata-rata skor ' . MasteryLevel::STRONG_PERCENT . '% ke atas dari sedikitnya ' . MasteryLevel::ENOUGH . ' soal. Ini ukuran latihan kami, bukan ambang resmi ujian.'); ?></p>
        </section>

        <?php if (! $isPremium) : ?>
            <?php echo View::render('ajakan-paket', ['tier' => Tier::Premium, 'title' => 'Lihat sampai ke tiap materi', 'termId' => $exam->id, 'points' => [
                'Penguasaan setiap materi, dari yang paling perlu diperkuat',
                'Materi yang paling sering belum tepat, dan latihan khusus untuk soal-soal itu',
                'Rata-rata waktumu per soal dibandingkan dengan waktu yang tersedia',
            ]]); ?>
        <?php else : ?>
            <div class="rl-belajar-dua">
                <section class="rl-kotak">
                    <h2>Yang paling sering belum tepat</h2>
                    <?php if ($mistakes === []) : ?>
                        <p>Semua jawaban terakhirmu sudah tepat. Coba paket yang belum pernah kamu kerjakan.</p>
                    <?php else : ?>
                        <ul class="rl-aktivitas">
                            <?php foreach ($mistakes as $topic) : ?>
                                <li><strong><?php echo esc_html($topic['name']); ?></strong><span><?php echo esc_html("{$topic['wrong']} dari {$topic['total']} soal belum tepat"); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                        <form method="post">
                            <?php View::action('perbaiki_salah'); ?>
                            <input type="hidden" name="kategori" value="<?php echo esc_attr((string) $exam->id); ?>">
                            <button class="rl-btn">Ulangi soal yang belum tepat</button>
                        </form>
                    <?php endif; ?>
                </section>
                <section class="rl-kotak">
                    <h2>Waktu per soal</h2>
                    <?php if ($pace['sections'] === []) : ?>
                        <p>Selesaikan satu simulasi berwaktu untuk melihat kecepatanmu.</p>
                    <?php else : ?>
                        <ul class="rl-aktivitas">
                            <?php foreach ($pace['sections'] as $section) : ?>
                                <li><strong><?php echo esc_html("{$section['name']}: {$seconds($section['seconds'])}"); ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                        <p><?php echo esc_html("Waktu yang tersedia rata-rata {$seconds($pace['allowed'])} per soal. Angkamu adalah perkiraan dari jarak antarjawaban di simulasi."); ?></p>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
