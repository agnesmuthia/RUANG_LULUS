<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Front\ExamForms;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['exams' => $exams, 'practice' => $practice, 'running' => $running, 'userId' => $userId] = $data;

$loginUrl = add_query_arg('lanjut', 'simulasi', Pages::url('masuk'));
?>
<div class="rl-simulasi">
    <?php View::alert(); ?>

    <?php foreach ($running as $attempt) : ?>
        <div class="rl-lanjut">
            <p><strong><?php echo esc_html($attempt->title); ?></strong> belum selesai<?php echo $attempt->deadline_at !== null ? '. Waktunya tetap berjalan.' : '.'; ?></p>
            <a class="rl-btn" href="<?php echo esc_url(ExamForms::url('ujian', (int) $attempt->id)); ?>">Lanjutkan</a>
        </div>
    <?php endforeach; ?>

    <?php if ($exams === [] && $practice === []) : ?>
        <div class="rl-siap">
            <h2>Soalnya sedang kami periksa</h2>
            <p>Setiap soal dibaca dan dicocokkan dengan sumbernya sebelum terbit. Daftar dan pilih target ujianmu, supaya simulasi pertamanya langsung muncul di dasbormu.</p>
            <a class="rl-btn" href="<?php echo esc_url(Pages::url($userId > 0 ? 'dasbor' : 'daftar')); ?>"><?php echo $userId > 0 ? 'Ke dasbor' : 'Daftar gratis'; ?></a>
        </div>
    <?php endif; ?>

    <?php if ($exams !== []) : ?>
        <h2>Simulasi</h2>
        <ul class="rl-simulasi-daftar">
            <?php foreach ($exams as $exam) : ?>
                <?php
                $tier = MembershipAccess::tierFor($userId, (int) $exam->term_id);
                $required = Tier::tryFrom((int) $exam->min_tier) ?? Tier::Pro;
                $left = $userId > 0 ? FreePlan::simulationsLeft($userId, $tier) : null;
                $isScheduled = $exam->starts_at !== null && $exam->starts_at > Time::now();
                $isLocked = ! $isScheduled && $userId > 0 && ! $tier->covers($required);
                ?>
                <li<?php echo $isLocked ? ' class="is-terkunci"' : ''; ?>>
                    <div>
                        <h3><?php echo esc_html($exam->title); ?></h3>
                        <?php if ($exam->description !== '' && ! $isLocked) : ?>
                            <p><?php echo esc_html($exam->description); ?></p>
                        <?php endif; ?>
                        <ul class="rl-rincian">
                            <?php foreach ($exam->sections as $section) : ?>
                                <li><strong><?php echo esc_html($section->question_count); ?></strong> <?php echo esc_html(get_term((int) $section->term_id)->name ?? 'Subtes'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="rl-simulasi-mulai">
                        <p class="rl-simulasi-waktu"><strong><?php echo esc_html($exam->duration_minutes); ?></strong> menit untuk <?php echo esc_html((string) $exam->question_total); ?> soal</p>
                        <?php if ($isScheduled) : ?>
                            <p>Dibuka <?php echo esc_html(Time::show($exam->starts_at, 'l, j F Y, H.i')); ?></p>
                        <?php elseif ($userId === 0) : ?>
                            <a class="rl-btn t" href="<?php echo esc_url($loginUrl); ?>">Masuk untuk mulai</a>
                        <?php elseif ($isLocked) : ?>
                            <p><strong>Khusus <?php echo esc_html($required->label()); ?></strong></p>
                            <small>Pembeliannya belum dibuka</small>
                        <?php elseif ($left === 0) : ?>
                            <p>Jatah simulasi gratis tujuh hari ini sudah terpakai. Latihan per materi tetap terbuka.</p>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                                <?php View::action('mulai_simulasi'); ?>
                                <input type="hidden" name="simulasi" value="<?php echo esc_attr($exam->id); ?>">
                                <button class="rl-btn t">Mulai simulasi</button>
                            </form>
                            <?php if ($left !== null) : ?>
                                <small>Sisa jatah gratis: <?php echo esc_html((string) $left); ?> simulasi dalam 7 hari</small>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($practice !== []) : ?>
        <h2 id="latihan">Latihan per materi</h2>
        <p class="rl-lead">Sepuluh soal sekali jalan. Pembahasannya langsung terbuka setelah kamu menjawab.</p>
        <ul class="rl-latihan">
            <?php foreach ($practice as ['category' => $category, 'exam' => $exam, 'total' => $total, 'topics' => $topics]) : ?>
                <?php
                $tier = MembershipAccess::tierFor($userId, $category->id);
                $levels = FreePlan::levels($tier);
                $left = $userId > 0 ? FreePlan::practiceLeft($userId, $tier) : null;
                ?>
                <li>
                    <h3><?php echo esc_html($category->name); ?></h3>
                    <p><?php echo esc_html(($exam ? "{$exam->name}, " : '') . number_format_i18n($total) . ' soal'); ?></p>
                    <?php if ($userId === 0) : ?>
                        <a class="rl-btn garis" href="<?php echo esc_url($loginUrl); ?>">Masuk untuk latihan</a>
                    <?php elseif ($left === 0) : ?>
                        <p>Kuota latihan gratis hari ini sudah habis. Kuota baru tersedia besok.</p>
                    <?php else : ?>
                        <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                            <?php View::action('mulai_latihan'); ?>
                            <?php if ($topics === []) : ?>
                                <input type="hidden" name="materi" value="<?php echo esc_attr((string) $category->id); ?>">
                            <?php else : ?>
                                <div class="rl-isian">
                                    <label for="rl-materi-<?php echo esc_attr((string) $category->id); ?>">Materi</label>
                                    <select name="materi" id="rl-materi-<?php echo esc_attr((string) $category->id); ?>">
                                        <option value="<?php echo esc_attr((string) $category->id); ?>">Semua materi</option>
                                        <?php foreach ($topics as $topic) : ?>
                                            <option value="<?php echo esc_attr((string) $topic['category']->id); ?>"><?php echo esc_html("{$topic['category']->name} ({$topic['total']})"); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div class="rl-isian">
                                <label for="rl-level-<?php echo esc_attr((string) $category->id); ?>">Tingkat</label>
                                <select name="level" id="rl-level-<?php echo esc_attr((string) $category->id); ?>">
                                    <option value="">Campuran</option>
                                    <?php foreach (Level::cases() as $level) : ?>
                                        <?php $isOpen = in_array($level, $levels, true); ?>
                                        <option value="<?php echo esc_attr($level->value); ?>"<?php disabled(! $isOpen); ?>><?php echo esc_html($level->label() . ($isOpen ? '' : ' (Premium)')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button class="rl-btn">Mulai latihan</button>
                            <?php if ($left !== null) : ?>
                                <small>Sisa kuota gratis hari ini: <?php echo esc_html((string) $left); ?> soal</small>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="rl-catatan">Tingkat dibuat oleh tim kami untuk membantu urutan belajar, bukan tingkat kesulitan resmi.</p>
    <?php endif; ?>
    <p class="rl-catatan">Belum menemukan tipe soal yang kamu cari? <a href="<?php echo esc_url(add_query_arg('perihal', 'soal', Pages::url('kontak'))); ?>">Minta contohnya</a>.</p>
</div>
