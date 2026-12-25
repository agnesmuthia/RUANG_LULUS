<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionAudio;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionWorkflow;
use RuangLulus\Core\Questions\QuestionType;
use RuangLulus\Core\Support\AuditLog;

/** Meninjau soal satu per satu, atau menerbitkan satu paket yang sudah selesai ditinjau di luar situs. */
final class ReviewPage
{
    public static function render(): void
    {
        $waiting = QuestionRepository::ids(['status' => QuestionStatus::InReview->value]);
        $id = absint($_GET['id'] ?? 0);
        $after = absint($_GET['setelah'] ?? 0);
        $position = array_search($after, $waiting, true);
        $id = $id ?: ($position === false ? $waiting[0] ?? 0 : $waiting[$position + 1] ?? $waiting[0]);
        $question = QuestionRepository::find($id);
        ?>
        <div class="wrap rl-admin">
            <h1>Tinjau Soal</h1>
            <?php Notice::show(); ?>
            <p><?php echo $waiting === [] ? 'Tidak ada soal yang menunggu tinjauan.' : esc_html(number_format_i18n(count($waiting)) . ' soal menunggu tinjauan.'); ?>
                <a href="<?php echo esc_url(Menu::url('rl-soal')); ?>">Kembali ke bank soal</a></p>
            <?php $question && self::question($question); ?>
            <?php $waiting !== [] && Capability::VerifyContent->allowed() && self::packetForm(); ?>
        </div>
        <?php
    }

    public static function handle(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::ManageQuestions, "rl_review_{$id}");

        $next = QuestionStatus::tryFrom(sanitize_key(wp_unslash($_POST['status'] ?? '')));
        $waiting = QuestionRepository::ids(['status' => QuestionStatus::InReview->value]);
        $position = array_search($id, $waiting, true);
        $reason = $next ? QuestionWorkflow::move($id, $next) : 'Pilih salah satu tombol.';
        $code = QuestionRepository::find($id)->code ?? '';

        Notice::flash($reason ?: "{$code}: {$next->label()}.", $reason !== '');

        // Lanjut ke soal menunggu berikutnya. Bila gagal, tetap di soal yang sama.
        $following = $position === false ? null : $waiting[$position + 1] ?? $waiting[0];
        $target = $reason !== '' || $following === null || $following === $id ? $id : $following;
        wp_safe_redirect(Menu::url('rl-tinjau', ['id' => $target]));
        exit;
    }

    /** Izin verifikasi dan pernyataan sudah memeriksa tetap wajib. Setiap soal tercatat dalam riwayatnya. */
    public static function publishPacket(): void
    {
        Menu::authorize(Capability::VerifyContent, 'rl_packet_publish');

        global $wpdb;

        $chosen = sanitize_text_field(wp_unslash($_POST['paket'] ?? ''));
        $packets = array_column(self::bundles(), 'packets', 'value')[$chosen] ?? array_values(array_intersect(QuestionRepository::packets(), [$chosen]));

        if (empty($_POST['sudah']) || $packets === []) {
            Notice::flash('Pilih paketnya dan centang pernyataan bahwa semua soalnya sudah diperiksa.', true);
            wp_safe_redirect(Menu::url('rl-tinjau'));
            exit;
        }

        // Seribu soal lebih bisa melewati batas waktu bawaan di hosting.
        set_time_limit(300);
        $reasons = [];
        $wpdb->query('START TRANSACTION');

        foreach ($packets as $packet) {
            foreach ([QuestionStatus::InReview->value => QuestionStatus::Verified, QuestionStatus::Verified->value => QuestionStatus::Published] as $from => $next) {
                foreach (QuestionRepository::ids(['status' => $from, 'packet' => $packet]) as $id) {
                    $reasons[] = QuestionWorkflow::move($id, $next);
                }
            }
        }

        $wpdb->query('COMMIT');
        $reasons = array_values(array_unique(array_filter($reasons)));
        $total = array_sum(array_map(static fn (string $packet): int => count(QuestionRepository::ids(['status' => QuestionStatus::Published->value, 'packet' => $packet])), $packets));
        $opened = empty($_POST['simulasi']) ? [] : self::publishExams($packets);
        $name = count($packets) === 1 ? "Paket {$packets[0]}" : count($packets) . ' paket';
        AuditLog::record('packet_published', 'question', 0, mb_strimwidth(implode(', ', $packets) . ", {$total} soal terbit", 0, 190, '…'));
        Notice::flash("{$name}: {$total} soal terbit." . ($opened === [] ? '' : ' Simulasi baru terbit: ' . implode(', ', $opened) . '.'), $reasons !== [], $reasons);
        wp_safe_redirect(Menu::url($reasons === [] ? 'rl-simulasi' : 'rl-tinjau'));
        exit;
    }

    /**
     * Menerbitkan simulasi draf yang semua soalnya sudah terbit.
     *
     * @param list<string> $packets
     * @return list<string> Judul simulasinya.
     */
    private static function publishExams(array $packets): array
    {
        $ready = array_filter(ExamRepository::all(), static fn (object $exam): bool => in_array($exam->packet, $packets, true)
            && $exam->status === ExamStatus::Draft->value && $exam->sections !== []
            && ExamRepository::shortages($exam, [QuestionStatus::Published]) === []);

        foreach ($ready as $exam) {
            ExamRepository::setStatus((int) $exam->id, ExamStatus::Published);
            AuditLog::record('exam_saved', 'exam', (int) $exam->id, ExamStatus::Published->value);
        }

        return array_values(array_column($ready, 'title'));
    }

    /**
     * Paket yang masih menunggu, digabung per ujian. Ujian dipisah supaya paket ujian lain tidak ikut terbit tanpa sengaja.
     *
     * @return list<array{value: string, label: string, packets: list<string>}>
     */
    private static function bundles(): array
    {
        $grouped = [];
        $jobs = JobExams::termIds();

        foreach (QuestionRepository::waitingPackets() as ['packet' => $packet, 'term_id' => $termId]) {
            // Paket SKB dipisah dari SKD, supaya keduanya tidak terbit bersamaan tanpa sengaja.
            $isJob = in_array((int) $termId, $jobs, true);
            $exam = $isJob ? Catalog::find($jobs[0]) : Catalog::examOf((int) $termId);

            if ($exam !== null) {
                $grouped[$exam->id] ??= ['value' => "ujian:{$exam->id}", 'name' => $isJob ? 'SKB CPNS' : $exam->name, 'packets' => []];
                $grouped[$exam->id]['packets'][$packet] = $packet;
            }
        }

        return array_values(array_map(static fn (array $group): array => [
            'value' => $group['value'],
            'label' => "Semua paket {$group['name']} yang menunggu (" . count($group['packets']) . ')',
            'packets' => array_values($group['packets']),
        ], array_filter($grouped, static fn (array $group): bool => count($group['packets']) > 1)));
    }

    private static function packetForm(): void
    {
        ?>
        <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <h2>Terbitkan paket sekaligus</h2>
            <p>Untuk paket yang semua soalnya sudah kamu tinjau, misalnya lewat halaman tinjauan.</p>
            <input type="hidden" name="action" value="rl_packet_publish">
            <?php wp_nonce_field('rl_packet_publish'); ?>
            <p><label for="rl-paket">Paket</label><br>
                <select id="rl-paket" name="paket" required>
                    <option value="">Pilih paket</option>
                    <?php foreach (self::bundles() as $bundle) : ?>
                        <option value="<?php echo esc_attr($bundle['value']); ?>"><?php echo esc_html($bundle['label']); ?></option>
                    <?php endforeach; ?>
                    <?php foreach (QuestionRepository::packets() as $packet) : ?>
                        <option><?php echo esc_html($packet); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <p><label><input type="checkbox" name="sudah" value="1" required> Saya sudah memeriksa semua soal, kunci, dan pembahasan di paket yang dipilih</label></p>
            <p><label><input type="checkbox" name="simulasi" value="1" checked> Terbitkan juga simulasinya bila soalnya sudah cukup</label></p>
            <button class="button">Verifikasi dan terbitkan paket</button>
        </form>
        <?php
    }

    private static function question(object $question): void
    {
        $status = QuestionStatus::from($question->status);
        $type = QuestionType::from($question->type);
        $best = max(array_column($question->options, 'weight') ?: [0]);
        ?>
        <article class="card rl-tinjau">
            <p>
                <strong><?php echo esc_html($question->code); ?></strong>
                <span class="rl-badge"><?php echo esc_html($status->label()); ?></span>
                <?php echo esc_html(implode(' · ', array_filter([
                    get_term((int) $question->term_id)->name ?? '',
                    $question->topic,
                    Level::tryFrom($question->level)?->label(),
                ]))); ?>
            </p>
            <?php if ($question->origin !== '') : ?>
                <p><small><?php echo esc_html($question->origin); ?></small></p>
            <?php endif; ?>
            <div class="rl-tinjau-soal"><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
            <?php echo QuestionImages::tag($question->image_id, 'Gambar soal'); ?>
            <?php echo QuestionAudio::tag($question->audio_id, 'Rekaman soal'); ?>
            <p><strong><?php echo esc_html($type->label()); ?>.</strong> <?php
                echo esc_html(match ($type) {
                    QuestionType::Short => 'Jawaban yang diterima:',
                    QuestionType::Multiple => 'Yang berwarna adalah jawaban benar. Nilainya didapat bila semuanya dipilih.',
                    QuestionType::Statements => 'Yang berwarna adalah pernyataan benar, sisanya salah.',
                    default => '',
                });
            ?></p>
            <ol type="A">
                <?php foreach ($question->options as $option) : ?>
                    <li class="<?php echo $option->weight === $best ? 'is-kunci' : ''; ?>">
                        <?php echo wp_kses_post(QuestionHtml::display($option->body)); ?>
                        <?php echo QuestionImages::tag($option->image_id, 'Gambar pilihan'); ?>
                        <small>skor <?php echo esc_html($option->weight); ?></small>
                    </li>
                <?php endforeach; ?>
            </ol>
            <h2>Pembahasan</h2>
            <div><?php echo wp_kses_post(QuestionHtml::display($question->explanation)) ?: '<em>Belum ada.</em>'; ?></div>
            <h2>Rujukan</h2>
            <p><strong>Indikator:</strong> <?php echo esc_html($question->indicator ?: 'belum diisi'); ?><br>
                <strong>Tahun acuan:</strong> <?php echo esc_html($question->reference_year ?? 'belum diisi'); ?><br>
                <strong>Sumber:</strong>
                <?php if ($question->source_url !== '') : ?>
                    <a href="<?php echo esc_url($question->source_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($question->source_name ?: $question->source_url); ?></a>
                <?php else : ?>
                    <?php echo esc_html($question->source_name ?: 'belum diisi'); ?>
                <?php endif; ?>
                <?php if ($question->source_note !== '') : ?>
                    <br><strong>Catatan:</strong> <?php echo esc_html($question->source_note); ?>
                <?php endif; ?>
            </p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rl_question_review">
                <input type="hidden" name="id" value="<?php echo esc_attr($question->id); ?>">
                <?php
                wp_nonce_field("rl_review_{$question->id}");

                foreach (self::buttons($status) as [$next, $label, $isPrimary]) {
                    if ($next->requiredCapability()->allowed()) {
                        printf(
                            '<button class="button%s" name="status" value="%s">%s</button> ',
                            $isPrimary ? ' button-primary' : '',
                            esc_attr($next->value),
                            esc_html($label),
                        );
                    }
                }
                ?>
                <a class="button" href="<?php echo esc_url(Menu::url('rl-soal', ['tampil' => 'ubah', 'id' => $question->id])); ?>">Ubah isi</a>
                <?php if ($status === QuestionStatus::InReview) : ?>
                    <a class="button" href="<?php echo esc_url(Menu::url('rl-tinjau', ['setelah' => $question->id])); ?>">Lewati dulu</a>
                <?php endif; ?>
            </form>
            <?php if ($status === QuestionStatus::InReview) : ?>
                <p><small>Sebelum memverifikasi: kerjakan soalnya sendiri, cocokkan kunci dan pembahasannya, lalu buka sumbernya.</small></p>
            <?php endif; ?>
        </article>
        <?php
    }

    /** @return list<array{QuestionStatus, string, bool}> */
    private static function buttons(QuestionStatus $status): array
    {
        return match ($status) {
            QuestionStatus::Draft => [[QuestionStatus::InReview, 'Ajukan untuk ditinjau', true]],
            QuestionStatus::InReview => [
                [QuestionStatus::Verified, 'Benar, verifikasi', true],
                [QuestionStatus::Draft, 'Kembalikan ke draf', false],
            ],
            QuestionStatus::Verified => [
                [QuestionStatus::Published, 'Terbitkan', true],
                [QuestionStatus::InReview, 'Tinjau ulang', false],
            ],
            QuestionStatus::Published => [[QuestionStatus::NeedsUpdate, 'Tandai perlu diperbarui', false]],
            QuestionStatus::NeedsUpdate, QuestionStatus::Archived => [[QuestionStatus::InReview, 'Ajukan untuk ditinjau', true]],
        };
    }
}
