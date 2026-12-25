<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Front\View;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

[
    'exams' => $exams, 'exam' => $exam, 'level' => $level, 'week' => $week, 'streak' => $streak,
    'challenges' => $challenges, 'badges' => $badges, 'avatar' => $avatar,
] = $data;

$number = static fn (int $value): string => number_format_i18n($value);
$owned = count(array_filter($badges, static fn (array $row): bool => $row['earned_at'] !== null));
$main = array_find($challenges, static fn (array $row): bool => $row['isOpen'] && $row['attempt'] === null);
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'pencapaian']); ?>
    <?php View::alert(); ?>

    <section class="rl-level">
        <img src="<?php echo esc_url(Avatar::url($avatar)); ?>" alt="" width="128" height="144">
        <div>
            <h2>Level <?php echo esc_html((string) $level['level']); ?></h2>
            <div class="rl-level-batang" role="progressbar" aria-label="Menuju level berikutnya" aria-valuenow="<?php echo esc_attr((string) $level['percent']); ?>" aria-valuemin="0" aria-valuemax="100" style="--n:<?php echo esc_attr((string) $level['percent']); ?>%"></div>
            <p><?php echo esc_html("{$number($level['next'] - $level['points'])} XP lagi menuju level " . ($level['level'] + 1) . '.'); ?></p>
            <dl class="rl-angka">
                <div><dt>Total XP</dt><dd><?php echo esc_html($number($level['points'])); ?></dd></div>
                <div><dt>Pekan ini</dt><dd><?php echo esc_html($number($week)); ?></dd></div>
                <div><dt>Hari beruntun</dt><dd><?php echo esc_html($number($streak)); ?></dd></div>
            </dl>
        </div>
    </section>

    <section class="rl-belajar-bagian">
        <h2>Tantangan</h2>
        <?php echo View::render('pilih-ujian', compact('exams', 'exam') + ['page' => 'pencapaian']); ?>
        <?php if ($challenges === []) : ?>
            <p>Tantangan untuk ujian ini dibuka setelah soalnya terbit.</p>
        <?php else : ?>
            <div class="rl-tantangan-daftar">
                <?php foreach ($challenges as $row) : ?>
                    <?php echo View::render('tantangan', ['row' => $row, 'exam' => $exam, 'isMain' => $row === $main]); ?>
                <?php endforeach; ?>
            </div>
            <p class="rl-catatan">Tantangan harian dan mingguan tidak memotong kuota latihan harianmu.</p>
        <?php endif; ?>
    </section>

    <section class="rl-belajar-bagian">
        <h2>Lencana</h2>
        <p><?php echo esc_html("{$owned} dari " . count($badges) . ' sudah terbuka.'); ?></p>
        <ul class="rl-lencana-daftar">
            <?php foreach ($badges as $row) : ?>
                <?php $badge = $row['badge']; ?>
                <li<?php echo $row['earned_at'] !== null ? ' class="is-punya"' : ''; ?>>
                    <?php echo View::render('lencana-gambar', ['badge' => $badge]); ?>
                    <div>
                        <h3><?php echo esc_html($badge->label()); ?></h3>
                        <p><?php echo esc_html($badge->description()); ?></p>
                        <?php if ($row['earned_at'] !== null) : ?>
                            <small>Didapat <?php echo esc_html(Time::show($row['earned_at'], 'j F Y')); ?></small>
                        <?php elseif ($badge->goal() > 1) : ?>
                            <div class="rl-level-batang" aria-hidden="true" style="--n:<?php echo esc_attr((string) $row['percent']); ?>%"></div>
                            <small><?php echo esc_html("{$number($row['count'])} dari {$number($badge->goal())}"); ?></small>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="rl-belajar-bagian" id="avatar">
        <h2>Avatar</h2>
        <form class="rl-avatar-pilih" method="post">
            <?php View::action('pilih_avatar'); ?>
            <?php foreach (Avatar::all() as $item) : ?>
                <?php $isOpen = $level['level'] >= $item['level']; ?>
                <button name="avatar" value="<?php echo esc_attr($item['slug']); ?>"<?php echo $isOpen ? '' : ' disabled'; ?><?php echo $item['slug'] === $avatar ? ' aria-pressed="true"' : ''; ?>>
                    <img src="<?php echo esc_url(Avatar::url($item['slug'])); ?>" alt="" width="64" height="72" loading="lazy">
                    <span><?php echo esc_html($item['name']); ?></span>
                    <?php if (! $isOpen) : ?>
                        <small>Level <?php echo esc_html((string) $item['level']); ?></small>
                    <?php elseif ($item['slug'] === $avatar) : ?>
                        <small>Dipakai</small>
                    <?php endif; ?>
                </button>
            <?php endforeach; ?>
        </form>
    </section>

    <details class="rl-fokus rl-cara-xp">
        <summary><strong>Cara mendapat XP</strong></summary>
        <ul>
            <li><span>Soal baru</span> 2 sampai 12 XP, sesuai skor jawabanmu</li>
            <li><span>Mengulang soal setelah sehari</span> sampai 2 XP</li>
            <li><span>Menyelesaikan simulasi</span> bonus 50 XP bila sedikitnya 80% soalnya dijawab</li>
            <li><span>Menyelesaikan tantangan</span> bonus 20 atau 60 XP</li>
        </ul>
    </details>
</div>
