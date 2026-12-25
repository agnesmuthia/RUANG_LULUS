<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Rewards\Leaderboard;

defined('ABSPATH') || exit;

[
    'isOpen' => $isOpen, 'canJoin' => $canJoin, 'alias' => $alias, 'avatar' => $avatar, 'isPro' => $isPro,
    'board' => $board, 'rows' => $rows, 'userId' => $userId, 'week' => $week,
] = $data;

$mine = array_find($rows, static fn (object $row): bool => $row->user_id === $userId);
$url = Pages::url('papan-peringkat');
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'papan-peringkat']); ?>
    <?php View::alert(); ?>

    <?php if (! $isOpen) : ?>
        <p class="rl-pesan">Papan peringkat sedang ditutup. XP dan lencanamu tetap dihitung.</p>
    <?php else : ?>
        <div class="rl-papan">
            <section>
                <h2>XP terbanyak pekan ini</h2>
                <p>Dihitung ulang setiap Senin, jadi semua orang mulai dari nol lagi.</p>
                <?php if ($isPro) : ?>
                    <nav class="rl-pilah" aria-label="Pilih papan">
                        <a href="<?php echo esc_url($url); ?>"<?php echo $board === Tier::Free ? ' aria-current="true"' : ''; ?>>Semua member</a>
                        <a href="<?php echo esc_url(add_query_arg('papan', 'pro', $url)); ?>"<?php echo $board === Tier::Pro ? ' aria-current="true"' : ''; ?>>Khusus Pro</a>
                    </nav>
                <?php endif; ?>
                <?php if ($rows === []) : ?>
                    <p class="rl-pesan">Papan pekan ini masih kosong. Ikut dan kerjakan satu latihan untuk menjadi yang pertama.</p>
                <?php else : ?>
                    <ol class="rl-papan-daftar">
                        <?php foreach ($rows as $row) : ?>
                            <li<?php echo $row === $mine ? ' class="is-kamu"' : ''; ?>>
                                <span><?php echo esc_html((string) $row->rank); ?></span>
                                <img src="<?php echo esc_url(Avatar::url($row->avatar)); ?>" alt="" width="40" height="45">
                                <strong><?php echo esc_html($row->alias . ($row === $mine ? ' (kamu)' : '')); ?></strong>
                                <em><?php echo esc_html(number_format_i18n($row->points)); ?> XP</em>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>

            <aside class="rl-kotak rl-kotak-utama">
                <?php if (! $canJoin) : ?>
                    <h2>Akun tim tidak ikut</h2>
                    <p>Tim bisa melihat kunci soal, jadi papan ini hanya untuk member.</p>
                <?php elseif ($alias === '') : ?>
                    <h2>Mau ikut?</h2>
                    <p>Member lain hanya melihat nama samaran, avatar, dan XP pekan ini. Nama asli, email, dan nilaimu tidak ditampilkan.</p>
                    <form method="post">
                        <?php View::action('ikut_papan'); ?>
                        <button class="rl-btn">Ikut papan peringkat</button>
                    </form>
                <?php else : ?>
                    <img src="<?php echo esc_url(Avatar::url($avatar)); ?>" alt="" width="64" height="72">
                    <h2><?php echo esc_html($alias); ?></h2>
                    <p>
                        <?php
                        echo esc_html(match (true) {
                            $mine !== null => number_format_i18n($week) . ' XP pekan ini.',
                            $week === 0 => 'Kamu belum mengumpulkan XP pekan ini. Satu latihan sudah cukup untuk mulai.',
                            default => number_format_i18n($week) . ' XP pekan ini. Papan menampilkan ' . Leaderboard::SIZE . ' teratas, jadi posisimu hanya kamu yang tahu.',
                        });
                        ?>
                    </p>
                    <p><a class="rl-tautan" href="<?php echo esc_url(Pages::url('pencapaian') . '#avatar'); ?>">Ganti avatar</a></p>
                    <form method="post">
                        <?php View::action('ikut_papan'); ?>
                        <button class="rl-btn garis">Ganti nama samaran</button>
                    </form>
                    <form method="post">
                        <?php View::action('keluar_papan'); ?>
                        <button class="rl-tombol-tautan">Berhenti ikut</button>
                    </form>
                <?php endif; ?>
            </aside>
        </div>
    <?php endif; ?>
</div>
