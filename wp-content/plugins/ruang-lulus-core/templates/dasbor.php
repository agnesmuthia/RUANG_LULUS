<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

[
    'user' => $user, 'tier' => $tier, 'targets' => $targets, 'goal' => $goal, 'today' => $today,
    'totals' => $totals, 'attempts' => $attempts, 'tryouts' => $tryouts, 'announcement' => $announcement,
    'examScores' => $examScores, 'running' => $running, 'weakest' => $weakest, 'access' => $access, 'ended' => $ended, 'rewards' => $rewards, 'avatar' => $avatar,
] = $data;

$progress = min(100, (int) round($today / $goal * 100));
$open = array_filter($targets, static fn ($target): bool 
    => $target->status === CategoryStatus::Open || ExamRepository::open(QuestionRepository::termTree($target->id)) !== []);
$scores = array_reverse(array_filter($examScores, static fn (object $attempt): bool => $attempt->percent !== null));
$trend = count($scores) > 1 ? (int) end($scores)->percent - (int) reset($scores)->percent : 0;
$accessName = static fn (object $row): string => (int) $row->term_id === 0 ? 'semua ujian' : Catalog::find((int) $row->term_id)->name ?? 'satu ujian';
?>
<div class="rl-dasbor">
    <header class="rl-dasbor-sapa">
        <a class="rl-avatar" href="<?php echo esc_url(Pages::url('pencapaian') . '#avatar'); ?>" aria-label="Ganti avatar"><img src="<?php echo esc_url(Avatar::url($avatar)); ?>" alt="" width="64" height="72"></a>
        <div>
            <h1>Halo, <?php echo esc_html($user->display_name); ?></h1>
            <p><span class="rl-lencana-tier"><?php echo esc_html($tier->label()); ?></span></p>
        </div>
        <nav aria-label="Akun">
            <a href="<?php echo esc_url(Pages::url('profil')); ?>">Profil</a>
            <a href="<?php echo esc_url(Pages::url('kontak')); ?>">Hubungi kami</a>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Keluar</a>
        </nav>
    </header>

    <?php echo View::render('menu-belajar', ['active' => 'dasbor']); ?>

    <?php if ($announcement !== '') : ?>
        <p class="rl-pesan"><?php echo esc_html($announcement); ?></p>
    <?php endif; ?>

    <?php foreach ($running as $attempt) : ?>
        <div class="rl-lanjut">
            <p><strong><?php echo esc_html($attempt->title); ?></strong> belum selesai<?php echo $attempt->deadline_at !== null ? '. Waktunya tetap berjalan.' : '.'; ?></p>
            <a class="rl-btn" href="<?php echo esc_url(ExamForms::url('ujian', (int) $attempt->id)); ?>">Lanjutkan</a>
        </div>
    <?php endforeach; ?>

    <?php if ($targets === []) : ?>
        <form class="rl-kotak rl-lebar-penuh" method="post">
            <h2>Kamu sedang menyiapkan ujian apa?</h2>
            <p>Pilihanmu menentukan isi dasbor ini dan membantu kami menentukan materi yang dibuat lebih dulu.</p>
            <?php
            View::action('target');
            echo View::render('pilih-target', ['targets' => []]);
            ?>
            <button class="rl-btn" type="submit">Simpan pilihan</button>
        </form>
    <?php endif; ?>

    <div class="rl-dasbor-grid">
        <section class="rl-kotak rl-kotak-utama">
            <h2>Target hari ini</h2>
            <div class="rl-cincin" style="--p:<?php echo esc_attr((string) $progress); ?>" role="img"
                aria-label="<?php echo esc_attr("{$today} dari {$goal} soal"); ?>">
                <strong><?php echo esc_html("{$today}/{$goal}"); ?></strong>
            </div>
            <p>
                <?php
                echo esc_html(match (true) {
                    $today >= $goal => 'Target hari ini tercapai. Istirahat juga bagian dari belajar.',
                    $today > 0 => 'Tinggal ' . ($goal - $today) . ' soal lagi untuk hari ini.',
                    $open !== [] => "Mulai dengan {$goal} soal. Sebentar saja sudah cukup.",
                    default => "Targetmu {$goal} soal per hari. Hitungannya mulai begitu latihan pertama dibuka.",
                });
                ?>
            </p>
            <p><a class="rl-btn" href="<?php echo esc_url(Pages::url('simulasi')); ?>">Pilih latihan</a></p>
            <a class="rl-tautan" href="<?php echo esc_url(Pages::url('profil')); ?>">Ubah target</a>
        </section>

        <section class="rl-kotak">
            <h2>Level <?php echo esc_html((string) $rewards['level']['level']); ?></h2>
            <div class="rl-level-batang" role="progressbar" aria-label="Menuju level berikutnya" aria-valuenow="<?php echo esc_attr((string) $rewards['level']['percent']); ?>" aria-valuemin="0" aria-valuemax="100" style="--n:<?php echo esc_attr((string) $rewards['level']['percent']); ?>%"></div>
            <p><?php echo esc_html(number_format_i18n($rewards['level']['points']) . ' XP' . ($rewards['streak'] > 0 ? ", {$rewards['streak']} hari berturut-turut." : '.')); ?></p>
            <?php if ($rewards['daily'] !== null) : ?>
                <?php echo View::render('tantangan', ['row' => $rewards['daily'], 'exam' => $rewards['exam']]); ?>
            <?php endif; ?>
            <a class="rl-tautan" href="<?php echo esc_url(Pages::url('pencapaian')); ?>">Tantangan dan lencana</a>
        </section>

        <?php if ($weakest !== null) : ?>
            <section class="rl-kotak">
                <h2>Saran latihan</h2>
                <p>
                    <?php
                    $weakName = Catalog::find((int) $weakest->term_id)->name ?? 'Materi ini';
                    echo esc_html("{$weakName} masih {$weakest->percent}% dari {$weakest->total} soal. Coba sepuluh soal lagi, soal yang belum pernah kamu lihat didahulukan.");
                    ?>
                </p>
                <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                    <?php View::action('mulai_latihan'); ?>
                    <input type="hidden" name="materi" value="<?php echo esc_attr($weakest->term_id); ?>">
                    <button class="rl-btn">Latihan <?php echo esc_html($weakName); ?></button>
                </form>
            </section>
        <?php endif; ?>

        <section class="rl-kotak">
            <h2>Progres belajar</h2>
            <?php if ($totals['answered'] > 0) : ?>
                <dl class="rl-angka">
                    <div><dt>Soal dikerjakan</dt><dd><?php echo esc_html(number_format_i18n($totals['answered'])); ?></dd></div>
                    <?php if ($totals['correct_percent'] !== null) : ?>
                        <div><dt>Jawaban benar</dt><dd><?php echo esc_html("{$totals['correct_percent']}%"); ?></dd></div>
                    <?php endif; ?>
                </dl>
            <?php else : ?>
                <p>Belum ada soal yang kamu kerjakan. Jumlah soal dan persentase benar akan muncul setelah latihan pertamamu.</p>
            <?php endif; ?>
            <?php if ($totals['answered'] > 0) : ?>
                <a class="rl-tautan" href="<?php echo esc_url(Pages::url('perkembangan')); ?>">Lihat per subtes</a>
            <?php endif; ?>
        </section>

        <section class="rl-kotak">
            <h2>Perkembangan nilai</h2>
            <?php if (count($scores) > 1) : ?>
                <ol class="rl-grafik">
                    <?php foreach ($scores as $attempt) : ?>
                        <li style="--n:<?php echo esc_attr((string) $attempt->percent); ?>">
                            <span><?php echo esc_html("{$attempt->percent}%"); ?></span>
                            <small><?php echo esc_html(Time::show($attempt->submitted_at, 'j/n')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p>
                    <?php
                    echo esc_html(match (true) {
                        $trend > 0 => "Naik {$trend} poin sejak pengerjaan pertama di grafik ini.",
                        $trend < 0 => 'Nilai terakhir lebih rendah. Lihat pembahasannya, lalu coba lagi bagian yang sulit.',
                        default => 'Nilaimu stabil. Coba tingkat kesulitan berikutnya.',
                    });
                    ?>
                </p>
            <?php else : ?>
                <p>Grafik muncul setelah kamu menyelesaikan dua simulasi, supaya perkembangannya bisa dibandingkan.</p>
            <?php endif; ?>
        </section>

        <?php if ($targets !== []) : ?>
            <section class="rl-kotak rl-lebar-penuh">
                <h2>Rekomendasi untukmu</h2>
                <ul class="rl-daftar-ujian">
                    <?php foreach ($targets as $target) : ?>
                        <li>
                            <a href="<?php echo esc_url($target->url); ?>">
                                <strong><?php echo esc_html($target->name); ?></strong>
                                <span><?php echo esc_html(Catalog::find($target->parentId)?->name ?? ''); ?></span>
                                <em><?php echo esc_html(Lessons::exist($target) ? 'Mulai belajar' : $target->status->label()); ?></em>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <section class="rl-kotak">
            <h2>Aktivitas terakhir</h2>
            <?php if ($attempts !== []) : ?>
                <ul class="rl-aktivitas">
                    <?php foreach (array_slice($attempts, 0, 4) as $attempt) : ?>
                        <li>
                            <strong><a href="<?php echo esc_url(ExamForms::url('hasil', (int) $attempt->id)); ?>"><?php echo esc_html($attempt->title ?? 'Latihan ' . (Catalog::find((int) $attempt->term_id)->name ?? '')); ?></a></strong>
                            <span>
                                <?php echo esc_html(Time::show($attempt->submitted_at, 'j M Y')); ?>
                                <?php echo $attempt->percent !== null ? esc_html("Nilai {$attempt->percent}%") : ''; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a class="rl-tautan" href="<?php echo esc_url(Pages::url('hasil')); ?>">Lihat semua riwayat</a>
            <?php else : ?>
                <p>Riwayat latihan dan simulasimu akan tercatat di sini.</p>
            <?php endif; ?>
        </section>

        <section class="rl-kotak">
            <h2>Jadwal tryout</h2>
            <?php if ($tryouts !== []) : ?>
                <ul class="rl-aktivitas">
                    <?php foreach ($tryouts as $tryout) : ?>
                        <li>
                            <strong><?php echo esc_html($tryout->title); ?></strong>
                            <span><?php echo esc_html(Time::show($tryout->starts_at, 'l, j F Y, H.i')); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <p>Belum ada tryout terjadwal.</p>
            <?php endif; ?>
        </section>

        <section class="rl-kotak rl-lebar-penuh rl-kotak-paket" id="paketmu">
            <?php if ($access !== []) : ?>
                <h2>Paketmu</h2>
                <ul class="rl-aktivitas">
                    <?php foreach ($access as $row) : ?>
                        <?php $days = Entitlements::daysLeft($row); ?>
                        <li>
                            <strong><?php echo esc_html(Tier::from((int) $row->tier)->label() . ' untuk ' . $accessName($row)); ?></strong>
                            <span><?php echo esc_html('Aktif sampai ' . Time::show($row->ends_at, 'j F Y') . ($days <= 7 ? ", tinggal {$days} hari" : '')); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else : ?>
                <h2>Kamu memakai paket gratis</h2>
                <?php if ($ended !== null) : ?>
                    <p><?php echo esc_html(Tier::from((int) $ended->tier)->label() . ' untuk ' . $accessName($ended) . ' berakhir pada ' . Time::show($ended->ends_at, 'j F Y') . '. Riwayat dan nilaimu tetap tersimpan.'); ?></p>
                <?php endif; ?>
                <?php if (! PaymentSettings::canOrder()) : ?>
                    <p>Pembelian Premium dan Pro belum dibuka. Kamu tidak perlu membayar apa pun saat ini.</p>
                    <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url(Tier::Premium)); ?>">Lihat paket</a></p>
                <?php endif; ?>
            <?php endif; ?>
            <?php $order = OrderRepository::openFor($user->ID); ?>
            <?php if ($order !== null) : ?>
                <p>Pesanan <?php echo esc_html(OrderRepository::title($order)); ?>: <a href="<?php echo esc_url(Checkout::orderUrl($order)); ?>"><?php echo esc_html(OrderStatus::from($order->status)->label()); ?></a></p>
            <?php elseif (PaymentSettings::canOrder()) : ?>
                <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url($tier === Tier::Pro ? Tier::Pro : Tier::Premium)); ?>"><?php echo $access === [] ? 'Pilih paket' : 'Perpanjang paket'; ?></a></p>
            <?php endif; ?>
        </section>
    </div>
</div>
