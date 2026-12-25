<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionWorkflow;
use RuangLulus\Core\Questions\ShortAnswer;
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

        $packet = sanitize_text_field(wp_unslash($_POST['paket'] ?? ''));

        if (empty($_POST['sudah']) || ! in_array($packet, QuestionRepository::packets(), true)) {
            Notice::flash('Pilih paketnya dan centang pernyataan bahwa semua soalnya sudah diperiksa.', true);
            wp_safe_redirect(Menu::url('rl-tinjau'));
            exit;
        }

        $reasons = [];

        foreach ([QuestionStatus::InReview->value => QuestionStatus::Verified, QuestionStatus::Verified->value => QuestionStatus::Published] as $from => $next) {
            foreach (QuestionRepository::ids(['status' => $from, 'packet' => $packet]) as $id) {
                $reasons[] = QuestionWorkflow::move($id, $next);
            }
        }

        $reasons = array_values(array_unique(array_filter($reasons)));
        $total = count(QuestionRepository::ids(['status' => QuestionStatus::Published->value, 'packet' => $packet]));
        AuditLog::record('packet_published', 'question', 0, "{$packet}, {$total} soal terbit");
        Notice::flash("Paket {$packet}: {$total} soal terbit." . ($reasons === [] ? ' Bila paketnya masih Draf, tekan Terbitkan di barisnya.' : ''), $reasons !== [], $reasons);
        wp_safe_redirect(Menu::url($reasons === [] ? 'rl-simulasi' : 'rl-tinjau'));
        exit;
    }

    private static function packetForm(): void
    {
        ?>
        <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <h2>Terbitkan satu paket sekaligus</h2>
            <p>Untuk paket yang semua soalnya sudah kamu tinjau, misalnya lewat halaman tinjauan.</p>
            <input type="hidden" name="action" value="rl_packet_publish">
            <?php wp_nonce_field('rl_packet_publish'); ?>
            <p><label for="rl-paket">Paket</label><br>
                <select id="rl-paket" name="paket">
                    <?php foreach (QuestionRepository::packets() as $packet) : ?>
                        <option><?php echo esc_html($packet); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <p><label><input type="checkbox" name="sudah" value="1" required> Saya sudah memeriksa semua soal, kunci, dan pembahasan di paket ini</label></p>
            <button class="button">Verifikasi dan terbitkan paket</button>
        </form>
        <?php
    }

    private static function question(object $question): void
    {
        $status = QuestionStatus::from($question->status);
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
            <?php if ($question->type === ShortAnswer::TYPE) : ?>
                <p><strong>Isian singkat.</strong> Jawaban yang diterima:</p>
            <?php endif; ?>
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
