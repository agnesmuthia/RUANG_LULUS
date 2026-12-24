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

/** Meninjau soal satu per satu. Verifikasi massal sengaja tidak disediakan. */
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
            <div class="rl-tinjau-soal"><?php echo wp_kses_post(QuestionHtml::display($question->body)); ?></div>
            <?php echo QuestionImages::tag($question->image_id, 'Gambar soal'); ?>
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
