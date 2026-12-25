<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Learning\LearningPath;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['exams' => $exams, 'exam' => $exam, 'path' => $path] = $data;

$form = static function (string $action, string $label, array $fields, string $class = 'rl-btn', string $url = ''): void {
    printf('<form method="post"%s>', $url === '' ? '' : ' action="' . esc_url($url) . '"');
    View::action($action);

    foreach ($fields as $name => $value) {
        printf('<input type="hidden" name="%s" value="%s">', esc_attr($name), esc_attr((string) $value));
    }

    printf('<button class="%s">%s</button></form>', esc_attr($class), esc_html($label));
};
?>
<div class="rl-belajar">
    <?php echo View::render('menu-belajar', ['active' => 'jalur-belajar']); ?>
    <?php View::alert(); ?>
    <?php echo View::render('pilih-ujian', compact('exams', 'exam') + ['page' => 'jalur-belajar']); ?>

    <?php if ($exam === null) : ?>
        <div class="rl-siap">
            <h2>Pilih target ujianmu dulu</h2>
            <p>Jalur belajar disusun untuk satu ujian yang soalnya sudah terbit.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url('profil')); ?>">Atur target ujian</a>
        </div>
    <?php elseif ($path === null) : ?>
        <?php echo View::render('ajakan-paket', ['tier' => Tier::Pro, 'title' => "Jalur belajar {$exam->name} yang mengikuti hasilmu", 'termId' => $exam->id, 'points' => [
            'Mulai dengan tes awal ' . LearningPath::PRETEST_SIZE . ' soal dari semua subtes',
            'Dapat tiga materi yang paling perlu diperkuat, lengkap dengan bacaannya',
            'Latihan naik bertahap dari yang mudah sampai yang sulit',
            'Ukur lagi lewat simulasi, lalu susun putaran berikutnya dari hasil terbarumu',
        ]]); ?>
        <p><a class="rl-tautan" href="<?php echo esc_url($exam->url); ?>">Lihat materi dan simulasi <?php echo esc_html($exam->name); ?></a></p>
    <?php else : ?>
        <?php ['round' => $round, 'pretest' => $pretest, 'focus' => $focus, 'simulation' => $simulation, 'isReady' => $isReady] = $path; ?>
        <ol class="rl-tahap">
            <li class="<?php echo $pretest === null ? 'is-kini' : 'is-beres'; ?>">
                <h2>Tes awal</h2>
                <?php if ($pretest === null) : ?>
                    <p><?php echo esc_html('Kerjakan ' . LearningPath::PRETEST_SIZE . ' soal dari semua subtes, tanpa batas waktu. Tidak perlu belajar dulu, karena tujuannya mencari titik mulaimu.'); ?></p>
                    <?php $form('tes_awal', 'Mulai tes awal', ['kategori' => $exam->id]); ?>
                <?php else : ?>
                    <p><?php echo esc_html('Selesai ' . Time::show($pretest->submitted_at, 'j F Y') . " dengan skor {$pretest->percent}%."); ?> <a href="<?php echo esc_url(ExamForms::url('hasil', (int) $pretest->id)); ?>">Lihat hasilnya</a></p>
                <?php endif; ?>
            </li>
            <?php // Hanya materi dan latihan yang sedang giliran yang ditonjolkan. ?>
            <?php $current = array_find($focus, static fn (array $item): bool => ! $item['isDone']); ?>
            <?php $isFocusDone = $focus !== [] && array_all($focus, static fn (array $item): bool => $item['isDone']); ?>
            <li id="fokus" class="<?php echo $isFocusDone ? 'is-beres' : ($pretest !== null ? 'is-kini' : ''); ?>">
                <h2><?php echo esc_html($round > 1 ? "Materi fokus, putaran {$round}" : 'Materi fokus'); ?></h2>
                <?php if ($pretest === null) : ?>
                    <p>Tiga materi yang paling perlu diperkuat muncul di sini setelah tes awal.</p>
                <?php elseif ($focus === []) : ?>
                    <p>Belum ada materi yang bisa dilatih untuk ujian ini. Langsung lanjut ke simulasi.</p>
                <?php endif; ?>
                <?php foreach ($focus as $item) : ?>
                    <details class="rl-fokus"<?php echo $item === $current ? ' open' : ''; ?>>
                        <summary>
                            <strong><?php echo esc_html($item['category']->name); ?></strong>
                            <span><?php echo esc_html(($item['subtest'] !== null && $item['subtest']->id !== $item['category']->id ? "{$item['subtest']->name}. " : '') . ($item['isDone'] ? 'Selesai' : "Skor awal {$item['before']}%" . ($item['now'] === null ? '' : ", sekarang {$item['now']}%"))); ?></span>
                        </summary>
                        <?php $nextDrill = array_find($item['drills'], static fn (array $drill): bool => ! $drill['isDone']); ?>
                        <ul>
                            <?php foreach ($item['lessons'] as ['post' => $post, 'isRead' => $isRead]) : ?>
                                <li class="<?php echo $isRead ? 'is-beres' : ''; ?>">
                                    <span>Baca <a href="<?php echo esc_url(get_permalink($post)); ?>"><?php echo esc_html(get_the_title($post)); ?></a></span>
                                    <?php if ($isRead) : ?>
                                        <small>Sudah dibaca</small>
                                    <?php else : ?>
                                        <?php $form('tandai_dibaca', 'Tandai sudah dibaca', ['kategori' => $exam->id, 'bacaan' => $post->ID], 'rl-btn garis'); ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                            <?php foreach ($item['drills'] as $drill) : ?>
                                <li class="<?php echo $drill['isDone'] ? 'is-beres' : ''; ?>">
                                    <span>Latihan tingkat <?php echo esc_html($drill['level']->label()); ?>
                                        <small><?php echo esc_html(match (true) {
                                            $drill['isDone'] => "Selesai dengan skor {$drill['percent']}%",
                                            $drill['answered'] === 0 => "Selesai bila skormu 70% dari sedikitnya {$drill['needed']} soal",
                                            default => "Skor {$drill['percent']}% dari {$drill['answered']} soal terakhir, targetnya 70%",
                                        }); ?></small></span>
                                    <?php $form('mulai_latihan', $drill['answered'] === 0 ? 'Mulai' : 'Latihan lagi', ['materi' => $item['category']->id, 'level' => $drill['level']->value], $drill === $nextDrill ? 'rl-btn' : 'rl-btn garis', Pages::url('simulasi')); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endforeach; ?>
            </li>
            <li class="<?php echo $simulation['done'] !== null ? 'is-beres' : ($isFocusDone ? 'is-kini' : ''); ?>">
                <h2>Simulasi</h2>
                <?php if ($simulation['done'] !== null) : ?>
                    <p><?php echo esc_html("Selesai dengan skor {$simulation['done']->percent}%."); ?> <a href="<?php echo esc_url(ExamForms::url('hasil', (int) $simulation['done']->id)); ?>">Lihat hasilnya</a></p>
                <?php elseif ($pretest === null) : ?>
                    <p>Satu simulasi berwaktu untuk mengukur hasil latihanmu.</p>
                <?php elseif ($simulation['next'] === null) : ?>
                    <p>Belum ada simulasi terbit untuk ujian ini.</p>
                <?php else : ?>
                    <p><?php echo esc_html("{$simulation['next']->title}, {$simulation['next']->duration_minutes} menit. " . ($isFocusDone ? 'Materi fokusmu sudah selesai, jadi ini waktunya mengukur.' : 'Sebaiknya selesaikan materi fokus dulu, tetapi kamu boleh mengerjakannya kapan saja.')); ?></p>
                    <?php $form('mulai_simulasi', 'Mulai simulasi', ['simulasi' => $simulation['next']->id], $isFocusDone ? 'rl-btn' : 'rl-btn garis', Pages::url('simulasi')); ?>
                <?php endif; ?>
            </li>
            <li class="<?php echo $isReady ? 'is-kini' : ''; ?>">
                <h2>Evaluasi</h2>
                <?php if (! $isReady) : ?>
                    <p>Setelah simulasi, bandingkan hasilmu di sini dan susun putaran berikutnya.</p>
                <?php else : ?>
                    <?php $measured = array_filter($focus, static fn (array $item): bool => $item['now'] !== null); ?>
                    <?php if ($measured !== []) : ?>
                        <table class="rl-banding-skor">
                            <thead><tr><th scope="col">Materi</th><th scope="col">Awal</th><th scope="col">Sekarang</th></tr></thead>
                            <tbody>
                                <?php foreach ($measured as $item) : ?>
                                    <tr><th scope="row"><?php echo esc_html($item['category']->name); ?></th><td><?php echo esc_html("{$item['before']}%"); ?></td><td><?php echo esc_html("{$item['now']}%"); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                    <p>Putaran berikutnya memilih tiga materi baru dari semua jawaban terakhirmu.</p>
                    <?php $form('putaran_baru', 'Mulai putaran berikutnya', ['kategori' => $exam->id]); ?>
                <?php endif; ?>
            </li>
        </ol>
        <p class="rl-catatan">Jalur ini disusun dari hasil latihanmu di Ruang Lulus. Ini saran belajar, bukan perkiraan kelulusan.</p>
    <?php endif; ?>
</div>
