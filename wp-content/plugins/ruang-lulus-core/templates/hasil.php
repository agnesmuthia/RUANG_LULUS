<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Front\LearningPages;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Knowledge\Recommendations;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Learning\LearningPath;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['attempt' => $attempt, 'items' => $items, 'scores' => $scores, 'isFull' => $isFull, 'locked' => $locked, 'points' => $points, 'badges' => $badges] = $data;

$isPractice = $attempt->exam_id === null;
$sections = $attempt->snapshot['sections'];
$sectionNames = array_column($sections, 'name', 'term_id');
$passed = 0;
$graded = 0;
$topics = [];
$rows = [];
$materials = [];

foreach ($items as $index => ['answer' => $answer, 'question' => $question]) {
    $chosen = $answer->option_id === null ? null : (int) $answer->option_id;
    $feedback = AttemptApi::feedback($question, $answer);
    $state = match (true) {
        $answer->answered_at === null => 'kosong',
        $feedback['benar'] => 'benar',
        $feedback['berbobot'] => 'sebagian',
        default => 'salah',
    };
    $rows[] = compact('index', 'answer', 'question', 'chosen', 'feedback', 'state');
    $topic = $question->topic ?: (get_term((int) $question->term_id)->name ?? 'Lainnya');
    $topics[$topic] ??= ['score' => 0, 'max' => 0, 'count' => 0];
    $topics[$topic]['score'] += (int) $answer->score;
    $topics[$topic]['max'] += $feedback['terbaik'];
    ++$topics[$topic]['count'];
    $materials[(int) $question->term_id][] = $feedback['terbaik'] > 0 ? max(0, (int) $answer->score) / $feedback['terbaik'] : 1;
}

$topics = array_map(static fn (array $topic): array
    => $topic + ['percent' => $topic['max'] > 0 ? (int) round(max(0, $topic['score']) / $topic['max'] * 100) : 0], $topics);
uasort($topics, static fn (array $a, array $b): int => $a['percent'] <=> $b['percent']);
$weak = array_slice(array_filter($topics, static fn (array $topic): bool => $topic['percent'] < 100), 0, 6, true);
$articles = Recommendations::for(array_map(static fn (array $scores): float => array_sum($scores) / count($scores), $materials), (int) $attempt->term_id);
$counts = array_count_values(array_column($rows, 'state')) + ['benar' => 0, 'salah' => 0, 'sebagian' => 0, 'kosong' => 0];

foreach ($sections as $section) {
    if ($section['passing'] !== null) {
        ++$graded;
        $passed += (int) (($scores[$section['term_id']]->score ?? 0) >= $section['passing']);
    }
}

$minutes = $attempt->deadline_at === null ? null : array_map(
    static fn (string $end): int => max(1, (int) round((strtotime($end) - strtotime($attempt->started_at)) / MINUTE_IN_SECONDS)),
    [min($attempt->submitted_at, $attempt->deadline_at), $attempt->deadline_at],
);
$saved = Bookmarks::ids((int) $attempt->user_id);
$kind = StudyKind::tryFrom($attempt->kind);
$level = Level::tryFrom($attempt->kind);
$exam = Catalog::examOf((int) $attempt->term_id);
$number = static fn (string|int|float|null $value): string => number_format_i18n((float) $value);
?>
<div class="rl-rapor">
    <?php if ($attempt->is_preview) : ?>
        <p class="rl-pesan">Ini percobaan draf. Hasilnya tidak masuk statistik, dan soalnya bisa jadi belum ditinjau.</p>
    <?php endif; ?>

    <header class="rl-rapor-kepala">
        <div>
            <h1><?php echo esc_html($attempt->snapshot['title']); ?></h1>
            <p><?php echo esc_html(Time::show($attempt->submitted_at, 'l, j F Y, H.i') . ($minutes === null ? '' : ". Selesai dalam {$minutes[0]} dari {$minutes[1]} menit")); ?></p>
            <?php if ($graded > 0) : ?>
                <p class="rl-rapor-pesan">
                    <?php
                    echo esc_html(match (true) {
                        $passed === $graded => 'Semua subtes sudah mencapai ambang nilai latihan ini.',
                        $passed === 0 => 'Belum ada subtes yang mencapai ambang. Mulai dari materi terlemah di bawah.',
                        default => "{$passed} dari {$graded} subtes sudah mencapai ambang.",
                    });
                    ?>
                </p>
            <?php elseif ($isPractice) : ?>
                <p class="rl-rapor-pesan">
                    <?php
                    $percent = $attempt->max_score > 0 ? $attempt->score / $attempt->max_score * 100 : 0;
                    echo esc_html(match (true) {
                        $kind === StudyKind::Pretest => 'Titik mulaimu sudah ketemu. Materi fokusnya menunggu di jalur belajarmu.',
                        $percent >= 80 => 'Materi ini sudah kuat. Coba tingkat berikutnya atau pindah ke materi lain.',
                        $percent >= 50 => 'Sudah lebih dari separuh. Baca pembahasan yang belum tepat, lalu ulangi sekali lagi.',
                        default => 'Tidak apa-apa, ini gunanya latihan. Baca pembahasannya dulu, lalu coba lagi pelan-pelan.',
                    });
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <p class="rl-rapor-nilai"><strong><?php echo esc_html($number($attempt->score)); ?></strong> dari <?php echo esc_html($number($attempt->max_score)); ?></p>
    </header>

    <?php if ($points > 0) : ?>
        <div class="rl-dapat">
            <strong><?php echo esc_html("+{$number($points)} XP"); ?></strong>
            <?php foreach ($badges as $badge) : ?>
                <span><?php echo View::render('lencana-gambar', ['badge' => $badge]); ?><?php echo esc_html("Lencana baru: {$badge->label()}"); ?></span>
            <?php endforeach; ?>
            <a class="rl-tautan" href="<?php echo esc_url(Pages::url('pencapaian')); ?>">Lihat pencapaian</a>
        </div>
    <?php endif; ?>

    <?php if (! $isPractice) : ?>
        <ul class="rl-rapor-subtes">
            <?php foreach ($sections as $section) : ?>
                <?php
                $row = $scores[$section['term_id']] ?? (object) ['score' => 0, 'max_score' => 0, 'answered' => 0, 'total' => $section['count']];
                $scale = max(1, (float) $row->max_score);
                $isPassed = $section['passing'] !== null && $row->score >= $section['passing'];
                ?>
                <li>
                    <h2><?php echo esc_html($section['name']); ?></h2>
                    <p class="rl-rapor-skor"><strong><?php echo esc_html($number($row->score)); ?></strong> dari <?php echo esc_html($number($row->max_score)); ?></p>
                    <div class="rl-rapor-batang<?php echo $isPassed ? ' is-lolos' : ''; ?>" aria-hidden="true"
                        style="--n:<?php echo esc_attr((string) round(max(0, $row->score) / $scale * 100, 1)); ?>%<?php echo $section['passing'] !== null ? esc_attr(';--a:' . round(min(100, $section['passing'] / $scale * 100), 1) . '%') : ''; ?>">
                        <?php echo $section['passing'] !== null ? '<i></i>' : ''; ?>
                    </div>
                    <?php if ($section['passing'] !== null) : ?>
                        <p><?php echo esc_html($isPassed ? "Mencapai ambang {$section['passing']}" : 'Kurang ' . $number($section['passing'] - $row->score) . " dari ambang {$section['passing']}"); ?></p>
                    <?php endif; ?>
                    <p><?php echo esc_html("{$row->answered} dari {$row->total} soal dijawab"); ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="rl-catatan">Ini hasil latihan, bukan perkiraan resmi kelulusan.<?php echo $graded > 0 ? ' Ambang nilai bisa berbeda untuk formasi khusus, jadi cocokkan dengan pengumuman resmi.' : ''; ?></p>
    <?php endif; ?>

    <?php if ($weak !== [] && $isFull) : ?>
        <section class="rl-rapor-lemah">
            <h2>Materi yang perlu diperkuat</h2>
            <ol>
                <?php foreach ($weak as $name => $topic) : ?>
                    <li style="--n:<?php echo esc_attr((string) $topic['percent']); ?>%">
                        <span><?php echo esc_html((string) $name); ?></span>
                        <strong><?php echo esc_html("{$topic['percent']}%"); ?></strong>
                        <small><?php echo esc_html("{$topic['count']} soal"); ?></small>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>

    <?php if ($articles !== []) : ?>
        <section class="rl-rapor-ilmu">
            <h2>Pelajari setelah ini</h2>
            <p>Materi untuk ujian ini, mulai dari yang nilaimu paling rendah.</p>
            <ul class="rl-kartu-ujian">
                <?php foreach ($articles as $article) : ?>
                    <li>
                        <a href="<?php echo esc_url(get_permalink($article)); ?>">
                            <h3><?php echo esc_html(get_the_title($article)); ?></h3>
                            <p><?php echo esc_html(wp_trim_words(get_the_excerpt($article), 22)); ?></p>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($attempt->open_count !== null) : ?>
        <?php $rest = ($attempt->snapshot['total'] ?? count($rows)) - count($rows); ?>
        <section class="rl-tawaran">
            <h2><?php echo esc_html("Paket ini masih punya {$rest} soal lagi"); ?></h2>
            <p>Yang baru kamu kerjakan adalah bagian gratisnya, <?php echo esc_html(count($rows) . ' dari ' . (count($rows) + $rest)); ?> soal. Sebagai member, kamu mengerjakan paket ini utuh dengan waktu penuh, jadi nilainya lebih dekat dengan kesiapanmu yang sebenarnya.</p>
            <ul>
                <li>Semua soal di paket ini terbuka, lengkap dengan pembahasannya</li>
                <?php if ($locked !== []) : ?>
                    <li><?php echo esc_html(count($locked) . ' paket lain dengan soal berbeda ikut terbuka'); ?></li>
                <?php endif; ?>
                <li>Bisa diulang tanpa batas mingguan</li>
            </ul>
            <?php if (PaymentSettings::isOpen()) : ?>
                <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url(Tier::Premium, (int) $attempt->term_id)); ?>">Pilih Premium</a></p>
            <?php endif; ?>
            <p><small><?php echo PaymentSettings::isOpen() ? '' : 'Pembelian member belum dibuka. '; ?>Kami tidak menjanjikan kelulusan, karena hasil akhirnya bergantung pada persiapanmu.</small></p>
        </section>
    <?php elseif ($locked !== []) : ?>
        <?php
        $gaps = [];

        foreach ($sections as $section) {
            $gaps[$section['name']] = $section['passing'] === null ? 0 : $section['passing'] - ($scores[$section['term_id']]->score ?? 0);
        }

        arsort($gaps);
        $weakest = array_key_first($gaps);
        $isFreeOffer = (int) $locked[0]->min_tier === Tier::Premium->value;
        $nextTier = $isFreeOffer ? 'Premium' : 'Pro';
        ?>
        <section class="rl-tawaran">
            <h2><?php echo esc_html(count($locked) . " paket {$nextTier} dengan soal yang berbeda"); ?></h2>
            <p>
                <?php echo esc_html($gaps[$weakest] > 0 ? "{$weakest} masih kurang {$number($gaps[$weakest])} dari ambang. " : 'Semua subtesmu sudah mencapai ambang. '); ?>
                Paket <?php echo esc_html($nextTier); ?> membantumu mengukur ulang dengan <?php echo esc_html($number(array_sum(array_column($locked, 'question_total')))); ?> soal yang belum ada di paket ini.
            </p>
            <ul>
                <li>Format, waktu, dan ambang nilainya sama dengan simulasi ini</li>
                <li>Setiap soal punya pembahasan dan mencantumkan sumbernya</li>
                <?php if ($isFreeOffer) : ?>
                    <li>Bisa diulang tanpa batas mingguan, dan perkembangan nilaimu tampil di dasbor</li>
                <?php endif; ?>
            </ul>
            <?php if (PaymentSettings::isOpen()) : ?>
                <p><a class="rl-btn t" href="<?php echo esc_url(Checkout::url($isFreeOffer ? Tier::Premium : Tier::Pro, (int) $attempt->term_id)); ?>">Pilih <?php echo esc_html($nextTier); ?></a></p>
            <?php endif; ?>
            <p><small><?php echo PaymentSettings::isOpen() ? '' : esc_html("Pembelian {$nextTier} belum dibuka. "); ?><?php echo $isFreeOffer ? 'Sementara itu, latihan gratis tetap bisa kamu pakai setiap hari. ' : ''; ?>Kami tidak menjanjikan kelulusan, karena hasil akhirnya bergantung pada persiapanmu dan persaingan formasi.</small></p>
        </section>
    <?php endif; ?>

    <section class="rl-rapor-soal">
        <h2>Pembahasan</h2>
        <?php if (! $isFull) : ?>
            <p class="rl-pesan">Akun gratis menampilkan kunci dan skor. Uraian lengkap dan analisis materi tersedia untuk Premium.</p>
        <?php endif; ?>
        <fieldset class="rl-saring">
            <legend>Tampilkan</legend>
            <?php
            $filters = ['semua' => ['Semua', count($rows)], 'benar' => ['Tepat', $counts['benar']], 'sebagian' => ['Sebagian', $counts['sebagian']],
                'salah' => ['Salah', $counts['salah']], 'kosong' => ['Kosong', $counts['kosong']]];
            ?>
            <?php foreach ($filters as $key => [$label, $count]) : ?>
                <?php if ($count > 0) : ?>
                    <label><input type="radio" name="saring" value="<?php echo esc_attr($key); ?>"<?php checked($key, 'semua'); ?>><span><?php echo esc_html("{$label} {$count}"); ?></span></label>
                <?php endif; ?>
            <?php endforeach; ?>
        </fieldset>
        <?php foreach ($rows as ['index' => $index, 'answer' => $answer, 'question' => $question, 'chosen' => $chosen, 'feedback' => $feedback, 'state' => $state]) : ?>
            <details class="rl-bahas is-<?php echo esc_attr($state); ?>">
                <summary>
                    <b><?php echo esc_html((string) ($index + 1)); ?></b>
                    <span><?php echo esc_html(QuestionHtml::excerpt($question->body, 14)); ?></span>
                    <em>
                        <?php
                        echo esc_html(match ($state) {
                            'benar' => $feedback['berbobot'] ? "Skor {$answer->score}" : 'Benar',
                            'sebagian' => "Skor {$answer->score} dari {$feedback['terbaik']}",
                            'salah' => $answer->score < 0 ? "Salah, skor {$answer->score}" : 'Salah',
                            'kosong' => 'Kosong',
                        });
                        ?>
                    </em>
                </summary>
                <?php echo View::render('pembahasan-soal', compact('question', 'feedback', 'chosen', 'isFull') + [
                    'sectionId' => (int) $answer->section_term_id,
                    'sectionName' => $sectionNames[(int) $answer->section_term_id] ?? '',
                    'isOpen' => true,
                    'isSaved' => in_array((int) $question->id, $saved, true),
                ]); ?>
            </details>
        <?php endforeach; ?>
    </section>

    <p class="rl-rapor-aksi">
        <?php if ($isPractice) : ?>
            <?php if ($kind === null) : ?>
                <button class="rl-btn" form="rl-lagi">Sepuluh soal lagi</button>
            <?php else : ?>
                <a class="rl-btn" href="<?php echo esc_url(LearningPages::url(match ($kind) {
                    StudyKind::Pretest => 'jalur-belajar',
                    StudyKind::Saved => 'soal-tersimpan',
                    StudyKind::Mistakes => 'perkembangan',
                    StudyKind::Daily, StudyKind::Weekly, StudyKind::Special => 'pencapaian',
                }, $exam)); ?>"><?php echo esc_html(match ($kind) {
                    StudyKind::Pretest => 'Lihat materi fokusmu',
                    StudyKind::Saved => 'Kembali ke soal tersimpan',
                    StudyKind::Mistakes => 'Lihat perkembanganmu',
                    StudyKind::Daily, StudyKind::Weekly, StudyKind::Special => 'Tantangan lainnya',
                }); ?></a>
            <?php endif; ?>
            <?php if ($level !== null && $exam !== null && LearningPath::isOpen((int) $attempt->user_id, $exam->id)) : ?>
                <a class="rl-btn garis" href="<?php echo esc_url(LearningPages::url('jalur-belajar', $exam)); ?>">Ke jalur belajar</a>
            <?php endif; ?>
        <?php else : ?>
            <?php $job = in_array((int) $attempt->term_id, JobExams::termIds(), true) ? Catalog::find((int) $attempt->term_id) : null; ?>
            <?php if ($job !== null) : ?>
                <a class="rl-btn" href="<?php echo esc_url("{$job->url}#materi"); ?>">Kembali ke materi</a>
            <?php else : ?>
                <a class="rl-btn" href="<?php echo esc_url(Pages::url('simulasi') . '#latihan'); ?>">Kuatkan lewat latihan</a>
            <?php endif; ?>
        <?php endif; ?>
        <a class="rl-btn garis" href="<?php echo esc_url(Pages::url('dasbor')); ?>">Ke dasbor</a>
    </p>
    <?php if ($isPractice && $kind === null) : ?>
        <form id="rl-lagi" method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
            <?php View::action('mulai_latihan'); ?>
            <input type="hidden" name="materi" value="<?php echo esc_attr($attempt->term_id); ?>">
            <input type="hidden" name="level" value="<?php echo esc_attr($attempt->kind); ?>">
        </form>
    <?php endif; ?>
</div>
