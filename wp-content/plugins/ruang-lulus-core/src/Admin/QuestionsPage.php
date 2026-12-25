<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Questions\Level;
use RuangLulus\Core\Questions\QuestionAudio;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionValidator;
use RuangLulus\Core\Questions\QuestionWorkflow;
use RuangLulus\Core\Questions\QuestionType;
use RuangLulus\Core\Support\Time;

/** Daftar bank soal, formulir tambah dan ubah, serta ekspor. */
final class QuestionsPage
{
    private const array ACTION_LABELS = ['dibuat' => 'Dibuat', 'diubah' => 'Isi diubah', 'paket' => 'Dipindahkan ke paket lain'];

    /** Aksi massal dan ekspor dijalankan sebelum halaman dicetak. */
    public static function load(): void
    {
        $action = sanitize_key(wp_unslash($_REQUEST['action'] ?? '-1'));
        $action = $action === '-1' ? sanitize_key(wp_unslash($_REQUEST['action2'] ?? '-1')) : $action;
        $status = QuestionStatus::tryFrom($action);

        if (isset($_GET['ekspor'])) {
            Menu::authorize(Capability::ManageQuestions, 'bulk-soal');
            self::export();
        }

        if ($status !== null && isset($_GET['soal']) && ! isset($_GET['filter_action'])) {
            Menu::authorize(Capability::ManageQuestions, 'bulk-soal');
            self::bulkMove($status, array_map(absint(...), (array) $_GET['soal']));
        }
    }

    public static function render(): void
    {
        echo '<div class="wrap rl-admin">';

        match ($_GET['tampil'] ?? '') {
            'tambah' => self::form(null),
            'ubah' => self::form(QuestionRepository::find(absint($_GET['id'] ?? 0))),
            default => self::list(),
        };

        echo '</div>';
    }

    public static function save(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::ManageQuestions, "rl_question_{$id}");

        $input = wp_unslash($_POST);
        ['data' => $data, 'errors' => $errors] = QuestionValidator::check($input);
        $back = $id > 0 ? ['tampil' => 'ubah', 'id' => $id] : ['tampil' => 'tambah'];

        if ($id > 0 && QuestionRepository::find($id) === null) {
            $errors[] = 'Soal ini sudah tidak ada.';
        }

        if (! in_array(QuestionRepository::idByCode($data['code']), [0, $id], true)) {
            $errors[] = "Kode {$data['code']} sudah dipakai soal lain.";
        }

        if ($errors !== []) {
            Notice::flash('Soal belum disimpan.', true, $errors, $input);
            self::go($back);
        }

        $missing = isset($input['ajukan']) ? QuestionValidator::missingForReview((object) $data) : [];
        $id = QuestionWorkflow::save($data, $id, isset($input['ajukan']) && $missing === [] ? QuestionStatus::InReview : QuestionStatus::Draft);

        Notice::flash($missing === []
            ? 'Soal disimpan.'
            : 'Soal disimpan sebagai draf. Lengkapi ' . implode(', ', $missing) . ' sebelum diajukan.');
        self::go(['tampil' => 'ubah', 'id' => $id]);
    }

    /** @param list<int> $ids */
    private static function bulkMove(QuestionStatus $status, array $ids): never
    {
        $reasons = array_filter(array_map(static fn (int $id): string => QuestionWorkflow::move($id, $status), $ids));
        $moved = count($ids) - count($reasons);

        Notice::flash("{$moved} soal dipindahkan ke {$status->label()}.", $moved === 0, array_values($reasons));
        self::go(array_filter(['status' => QuestionsTable::filters()['status']]));
    }

    private static function export(): never
    {
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bank-soal-' . wp_date('Y-m-d') . '.csv"');
        echo QuestionCsv::export(QuestionRepository::ids(QuestionsTable::filters()));
        exit;
    }

    private static function list(): void
    {
        $table = new QuestionsTable();
        $table->prepare_items();
        $waiting = QuestionRepository::countByStatus()[QuestionStatus::InReview->value] ?? 0;
        ?>
        <h1 class="wp-heading-inline">Bank Soal</h1>
        <a class="page-title-action" href="<?php echo esc_url(Menu::url('rl-soal', ['tampil' => 'tambah'])); ?>">Tambah soal</a>
        <a class="page-title-action" href="<?php echo esc_url(Menu::url('rl-impor')); ?>">Impor</a>
        <hr class="wp-header-end">
        <?php Notice::show(); ?>
        <?php if ($waiting > 0 && Capability::VerifyContent->allowed()) : ?>
            <p><?php echo esc_html(number_format_i18n($waiting)); ?> soal menunggu dibaca. <a href="<?php echo esc_url(Menu::url('rl-tinjau')); ?>">Mulai meninjau</a></p>
        <?php endif; ?>
        <?php $table->views(); ?>
        <form method="get">
            <input type="hidden" name="page" value="rl-soal">
            <input type="hidden" name="status" value="<?php echo esc_attr(QuestionsTable::filters()['status']); ?>">
            <?php
            $table->search_box('Cari soal', 'rl-soal');
            $table->display();
            ?>
        </form>
        <?php
    }

    private static function form(?object $question): void
    {
        $title = $question ? "Ubah soal {$question->code}" : 'Tambah soal';
        echo '<h1>' . esc_html($title) . '</h1>';
        $old = Notice::show();
        $value = static fn (string $key): string => (string) ($old[$key] ?? $question->$key ?? '');
        $options = $old['options'] ?? array_map(static fn (object $option): array => (array) $option, $question->options ?? []);
        $status = $question ? QuestionStatus::from($question->status) : null;
        $type = QuestionType::fromInput((string) ($old['type'] ?? QuestionType::tryFrom($question->type ?? '')?->input() ?? '')) ?? QuestionType::Single;
        $isShort = $type === QuestionType::Short;
        $keys = $old['answers'] ?? ($isShort ? implode(' | ', array_column($options, 'body')) : '');
        $points = $old['points'] ?? ($isShort ? $options[0]['weight'] ?? 1 : 1);
        $options = $isShort ? [] : $options;
        ?>
        <?php if ($status) : ?>
            <p>
                Status: <strong><?php echo esc_html($status->label()); ?></strong>.
                <a href="<?php echo esc_url(Menu::url('rl-tinjau', ['id' => $question->id])); ?>">Lihat seperti yang dilihat member</a>
            </p>
            <?php if (in_array($status, [QuestionStatus::Verified, QuestionStatus::Published], true)) : ?>
                <div class="notice notice-warning inline"><p>Bila isinya diubah, soal ini ditarik dari latihan dan simulasi baru sampai ditinjau lagi.</p></div>
            <?php endif; ?>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rl-form-soal">
            <input type="hidden" name="action" value="rl_question_save">
            <input type="hidden" name="id" value="<?php echo esc_attr((string) ($question->id ?? 0)); ?>">
            <?php wp_nonce_field('rl_question_' . ($question->id ?? 0)); ?>
            <div class="rl-baris">
                <?php
                self::text('code', 'Kode', $value('code'), ['required' => true, 'maxlength' => 40, 'placeholder' => 'CPNS-TIU-201']);
                ?>
                <p><label for="rl-term_id">Kategori</label>
                    <?php
                    wp_dropdown_categories([
                        'taxonomy' => CategoryTaxonomy::NAME,
                        'name' => 'term_id',
                        'id' => 'rl-term_id',
                        'hide_empty' => false,
                        'hierarchical' => true,
                        'selected' => (int) $value('term_id'),
                    ]);
                    ?>
                </p>
                <p><label for="rl-level">Level</label>
                    <select id="rl-level" name="level">
                        <?php foreach (Level::cases() as $level) : ?>
                            <option value="<?php echo esc_attr($level->value); ?>"<?php selected($value('level'), $level->value); ?>><?php echo esc_html($level->label()); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
            </div>
            <div class="rl-baris">
                <?php
                self::text('topic', 'Materi', $value('topic'), ['maxlength' => 190]);
                self::text('indicator', 'Indikator', $value('indicator'), ['maxlength' => 255]);
                ?>
            </div>
            <p><label for="rl-body">Pertanyaan</label>
                <textarea id="rl-body" name="body" rows="6" required><?php echo esc_textarea($value('body')); ?></textarea>
                <small><?php echo esc_html(QuestionHtml::HINT); ?></small></p>
            <?php self::image('image_id', (int) $value('image_id'), 'Gambar soal'); ?>
            <?php self::image('audio_id', (int) $value('audio_id'), 'Rekaman suara', true); ?>

            <h2>Jawaban</h2>
            <p><label for="rl-type">Bentuk soal</label>
                <select id="rl-type" name="type">
                    <?php foreach (QuestionType::choices() as $choice) : ?>
                        <option value="<?php echo esc_attr($choice->input()); ?>"<?php selected($choice === $type); ?>><?php echo esc_html($choice->label()); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <div class="rl-baris rl-untuk-isian">
                <?php
                self::text('answers', 'Jawaban yang diterima, pisahkan dengan tanda |', (string) $keys, ['placeholder' => '1024 | seribu dua puluh empat']);
                self::text('points', 'Poin bila benar', (string) $points, ['type' => 'number', 'min' => 1, 'max' => QuestionValidator::MAX_WEIGHT]);
                ?>
            </div>
            <div class="rl-untuk-pilihan">
            <p>Skor adalah nilai soal, dari 1 sampai 5, dan pilihan yang salah diisi 0.</p>
            <ul class="ul-disc">
                <li>Pilihan ganda: skor hanya pada satu kunci. Soal seperti TKP: isi skor 1 sampai 5 pada setiap pilihan.</li>
                <li>Pilihan ganda kompleks: isi skor yang sama pada semua jawaban benar.</li>
                <li>Benar atau salah: tulis satu pernyataan di setiap pilihan, lalu isi skor yang sama pada semua pernyataan yang benar. Sedikitnya satu pernyataan harus benar.</li>
            </ul>
            <?php for ($index = 0; $index < QuestionValidator::MAX_OPTIONS; ++$index) : ?>
                <?php $letter = chr(65 + $index); ?>
                <fieldset class="rl-pilihan">
                    <legend>Pilihan <?php echo esc_html($letter); ?></legend>
                    <textarea name="options[<?php echo esc_attr((string) $index); ?>][body]" rows="2" aria-label="Isi pilihan <?php echo esc_attr($letter); ?>"><?php echo esc_textarea((string) ($options[$index]['body'] ?? '')); ?></textarea>
                    <label>Skor
                        <input type="number" min="0" max="<?php echo esc_attr((string) QuestionValidator::MAX_WEIGHT); ?>" name="options[<?php echo esc_attr((string) $index); ?>][weight]"
                            value="<?php echo esc_attr((string) ($options[$index]['weight'] ?? 0)); ?>">
                    </label>
                    <?php self::image("options[{$index}][image_id]", (int) ($options[$index]['image_id'] ?? 0), "Gambar pilihan {$letter}"); ?>
                </fieldset>
            <?php endfor; ?>
            </div>

            <h2>Pembahasan dan sumber</h2>
            <p><label for="rl-explanation">Pembahasan</label>
                <textarea id="rl-explanation" name="explanation" rows="8"><?php echo esc_textarea($value('explanation')); ?></textarea>
                <small>Jangan menyebut huruf pilihan, karena urutannya diacak untuk setiap member.</small></p>
            <div class="rl-baris">
                <?php
                self::text('source_name', 'Nama sumber', $value('source_name'), ['maxlength' => 255]);
                self::text('source_url', 'Alamat sumber', $value('source_url'), ['type' => 'url', 'maxlength' => 500, 'placeholder' => 'https://']);
                ?>
            </div>
            <div class="rl-baris">
                <?php
                self::text('reference_year', 'Tahun acuan', $value('reference_year'), ['type' => 'number', 'min' => 1945, 'max' => (int) gmdate('Y') + 1]);
                self::text('packet', 'Paket simulasi (boleh kosong)', $value('packet'), ['maxlength' => 40, 'placeholder' => 'cpns-01']);
                self::text('source_note', 'Catatan sumber (hanya terlihat tim)', $value('source_note'), ['maxlength' => 255]);
                ?>
            </div>
            <?php self::text('origin', 'Asal soal, tampil kecil di atas pertanyaan (boleh kosong)', $value('origin'), ['maxlength' => 190, 'placeholder' => 'Soal asli OSN-K Informatika 2026, nomor 12']); ?>
            <p class="submit">
                <?php if ($status === null || $status === QuestionStatus::Draft) : ?>
                    <button class="button button-primary" name="ajukan" value="1">Simpan dan ajukan untuk ditinjau</button>
                    <button class="button">Simpan sebagai draf</button>
                <?php else : ?>
                    <button class="button button-primary">Simpan perubahan</button>
                <?php endif; ?>
            </p>
        </form>
        <?php
        $question && self::history((int) $question->id);
    }

    private static function history(int $id): void
    {
        $revisions = QuestionRepository::revisions($id);

        if ($revisions === []) {
            return;
        }

        echo '<h2>Riwayat</h2><ul class="ul-disc">';

        foreach ($revisions as $revision) {
            printf(
                '<li>%s, %s oleh %s</li>',
                esc_html(self::ACTION_LABELS[$revision->action] ?? 'Dipindahkan ke ' . (QuestionStatus::tryFrom($revision->action)?->label() ?? $revision->action)),
                esc_html(Time::show($revision->created_at, 'j M Y H.i')),
                esc_html(get_userdata((int) $revision->editor_id)->display_name ?? 'pengguna yang sudah dihapus'),
            );
        }

        echo '</ul>';
    }

    /** @param array<string, string|int|bool> $attributes */
    private static function text(string $name, string $label, string $value, array $attributes = []): void
    {
        printf('<p><label for="rl-%1$s">%2$s</label><input id="rl-%1$s" name="%1$s" value="%3$s"', esc_attr($name), esc_html($label), esc_attr($value));

        foreach ($attributes + ['type' => 'text'] as $key => $attribute) {
            printf(' %s="%s"', esc_attr($key), esc_attr((string) $attribute));
        }

        echo '></p>';
    }

    /** Tombolnya dihidupkan oleh assets/admin-soal.js. */
    private static function image(string $name, int $id, string $label, bool $isAudio = false): void
    {
        printf(
            '<div class="rl-gambar" data-rl-gambar="%s"><input type="hidden" name="%s" value="%s"><span data-pratinjau>%s</span>'
            . '<button type="button" class="button" data-pilih>%s</button> <button type="button" class="button-link-delete" data-hapus%s>Hapus</button></div>',
            $isAudio ? 'audio' : 'image',
            esc_attr($name),
            esc_attr((string) $id),
            $isAudio ? QuestionAudio::tag($id, '') : QuestionImages::tag($id, $label),
            esc_html($label),
            $id > 0 ? '' : ' hidden',
        );
    }

    /** @param array<string, mixed> $query */
    private static function go(array $query): never
    {
        wp_safe_redirect(Menu::url('rl-soal', $query));
        exit;
    }
}
