<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\LearningPages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Learning\StudyReport;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['report' => $report, 'week' => $week, 'isMailed' => $isMailed, 'user' => $user] = $data;
$weekUrl = static fn (int $number): string => add_query_arg('pekan', $number, LearningPages::url('laporan-belajar'));
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'laporan-belajar']); ?>
    <?php View::alert(); ?>

    <?php if ($report === null) : ?>
        <?php echo View::render('ajakan-paket', ['tier' => Tier::Pro, 'title' => 'Laporan belajar setiap pekan', 'termId' => 0, 'points' => [
            'Jumlah soal, hari belajar, dan rata-rata skormu dibandingkan pekan sebelumnya',
            'Subtes yang naik dan materi yang perlu diperkuat, untuk setiap ujian',
            'Bisa dicetak atau disimpan sebagai PDF, dan dikirim ke emailmu setiap Senin',
        ]]); ?>
    <?php else : ?>
        <nav class="rl-laporan-pekan" aria-label="Pilih pekan">
            <?php if ($week < 12) : ?>
                <a href="<?php echo esc_url($weekUrl($week + 1)); ?>">Pekan sebelumnya</a>
            <?php endif; ?>
            <?php if ($week > 0) : ?>
                <a href="<?php echo esc_url($weekUrl($week - 1)); ?>">Pekan berikutnya</a>
            <?php endif; ?>
            <button type="button" class="rl-btn garis" data-rl-cetak>Cetak atau simpan PDF</button>
        </nav>
        <article class="rl-laporan">
            <header>
                <h2><?php echo esc_html(StudyReport::period($report)); ?></h2>
                <p><?php echo esc_html($user->display_name); ?></p>
                <p class="rl-lead"><?php echo esc_html(StudyReport::summary($report)); ?></p>
            </header>
            <?php if ($report['now']['answered'] > 0) : ?>
                <dl class="rl-angka">
                    <div><dt>Soal selesai</dt><dd><?php echo esc_html(number_format_i18n($report['now']['answered'])); ?></dd></div>
                    <div><dt>Rata-rata skor</dt><dd><?php echo esc_html("{$report['now']['percent']}%"); ?></dd></div>
                    <div><dt>Sesi</dt><dd><?php echo esc_html((string) $report['now']['sessions']); ?></dd></div>
                </dl>
                <?php $most = max(1, ...array_values($report['days'])); ?>
                <ol class="rl-hari is-pekan" aria-label="Soal yang dijawab setiap hari">
                    <?php foreach ($report['days'] as $date => $count) : ?>
                        <li style="--n:<?php echo esc_attr((string) round($count / $most * 100)); ?>"<?php echo $count === 0 ? ' class="is-kosong"' : ''; ?>>
                            <span><?php echo esc_html((string) $count); ?></span>
                            <small><?php echo esc_html(Time::show("{$date} 05:00:00", 'l')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
            <?php foreach ($report['exams'] as ['exam' => $exam, 'subtests' => $subtests, 'weak' => $weak, 'mistakes' => $mistakes]) : ?>
                <section>
                    <h3><?php echo esc_html($exam->name); ?></h3>
                    <table class="rl-banding-skor">
                        <thead><tr><th scope="col">Subtes</th><th scope="col">Sebelum pekan ini</th><th scope="col">Akhir pekan</th></tr></thead>
                        <tbody>
                            <?php foreach ($subtests as $row) : ?>
                                <tr><th scope="row"><?php echo esc_html($row['category']->name); ?></th><td><?php echo esc_html($row['before'] === null ? 'Belum ada' : "{$row['before']}%"); ?></td><td><?php echo esc_html("{$row['percent']}%"); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ($weak !== []) : ?>
                        <p><strong>Perkuat berikutnya:</strong> <?php echo esc_html(implode(', ', array_map(static fn (array $topic): string => "{$topic['category']->name} ({$topic['percent']}%)", $weak))); ?>.</p>
                    <?php endif; ?>
                    <?php if ($mistakes !== []) : ?>
                        <p><strong>Paling sering belum tepat pekan ini:</strong> <?php echo esc_html(implode(', ', array_column($mistakes, 'name'))); ?>.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
            <p class="rl-catatan">Laporan ini dihitung dari latihan di Ruang Lulus. Ini bukan nilai resmi dan bukan perkiraan kelulusan.</p>
        </article>
        <form class="rl-laporan-email" method="post">
            <?php View::action('email_laporan'); ?>
            <?php if ($isMailed) : ?>
                <p>Laporan dikirim ke emailmu setiap Senin pagi.</p>
                <button class="rl-btn garis">Berhenti kirim email</button>
            <?php else : ?>
                <input type="hidden" name="aktif" value="1">
                <p>Mau laporan ini datang sendiri setiap Senin pagi?</p>
                <button class="rl-btn garis">Kirim ke emailku</button>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
