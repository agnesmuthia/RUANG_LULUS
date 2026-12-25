<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Questions\QuestionValidator;
use RuangLulus\Core\Support\AuditLog;

/** Menyusun paket simulasi: subtes, jumlah soal, waktu, ambang nilai, dan jadwal. */
final class ExamsPage
{
    private const int MAX_SECTIONS = 6;

    public static function render(): void
    {
        echo '<div class="wrap rl-admin">';

        match ($_GET['tampil'] ?? '') {
            'tambah' => self::form(null),
            'ubah' => self::form(ExamRepository::find(absint($_GET['id'] ?? 0))),
            default => self::list(),
        };

        echo '</div>';
    }

    public static function save(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::VerifyContent, "rl_exam_{$id}");

        $input = wp_unslash($_POST);
        $number = static fn (string $key, int $min, int $max): int => max($min, min($max, absint($input[$key] ?? 0)));
        $status = ExamStatus::tryFrom((string) ($input['status'] ?? '')) ?? ExamStatus::Draft;
        $current = $id > 0 ? ExamRepository::find($id) : null;
        $sections = self::sections((array) ($input['sections'] ?? []));
        $data = [
            'term_id' => absint($input['term_id'] ?? 0),
            'title' => mb_substr(sanitize_text_field((string) ($input['title'] ?? '')), 0, 190),
            'description' => sanitize_textarea_field((string) ($input['description'] ?? '')),
            'duration_minutes' => $number('duration_minutes', 0, 600),
            'packet' => QuestionValidator::packet((string) ($input['packet'] ?? '')),
            'min_tier' => (Tier::tryFrom(absint($input['min_tier'] ?? 0)) ?? Tier::Free)->value,
            'free_questions' => $number('free_questions', 0, 1800),
            'shuffle_questions' => isset($input['shuffle_questions']) ? 1 : 0,
            'shuffle_options' => isset($input['shuffle_options']) ? 1 : 0,
            'wrong_penalty' => $number('wrong_penalty', 0, 5),
            'reference_year' => $number('reference_year', 0, 2100) ?: null,
            'starts_at' => self::toUtc((string) ($input['starts_at'] ?? '')),
            'ends_at' => self::toUtc((string) ($input['ends_at'] ?? '')),
        ];
        $errors = array_keys(array_filter([
            'Judul belum diisi.' => $data['title'] === '',
            'Pilih kategori ujian.' => ! term_exists($data['term_id'], CategoryTaxonomy::NAME),
            'Lama pengerjaan belum diisi.' => $data['duration_minutes'] === 0,
            'Isi minimal satu subtes beserta jumlah soalnya.' => $sections === [],
            'Soal gratis harus lebih sedikit daripada jumlah semua soal. Isi 0 bila semuanya gratis.' => $data['free_questions'] > 0 && $data['free_questions'] >= array_sum(array_column($sections, 'question_count')),
            'Soal gratis hanya berlaku untuk simulasi yang terbuka untuk semua member.' => $data['free_questions'] > 0 && $data['min_tier'] !== Tier::Free->value,
            'Waktu tutup harus setelah waktu buka.' => $data['starts_at'] && $data['ends_at'] && $data['starts_at'] >= $data['ends_at'],
            'Simulasi ini sudah tidak ada.' => $id > 0 && $current === null,
        ]));
        $shortages = $status === ExamStatus::Published
            ? ExamRepository::shortages((object) ['packet' => $data['packet'], 'sections' => array_map(static fn (array $row): object => (object) $row, $sections)], [QuestionStatus::Published])
            : [];

        if ($errors !== []) {
            Notice::flash('Simulasi belum disimpan.', true, $errors, $input);
            self::go($id > 0 ? ['tampil' => 'ubah', 'id' => $id] : ['tampil' => 'tambah']);
        }

        $status = $shortages === [] ? $status : ExamStatus::Draft;
        $slug = $current->slug ?? substr(sanitize_title($data['title']), 0, 170) . '-' . strtolower(wp_generate_password(6, false));
        $id = ExamRepository::save([...$data, 'slug' => $slug, 'status' => $status->value], $sections, $id);
        AuditLog::record('exam_saved', 'exam', $id, $status->value);

        $shortages === []
            ? Notice::flash('Simulasi disimpan.')
            : Notice::flash('Disimpan sebagai draf, karena soal terbitnya belum cukup.', true, $shortages);
        self::go(['tampil' => 'ubah', 'id' => $id]);
    }

    /** Tombol "Terbitkan" di daftar, untuk draf yang semua soalnya sudah terbit. */
    public static function publish(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::VerifyContent, "rl_exam_publish_{$id}");

        $exam = ExamRepository::find($id);
        $shortages = $exam === null ? [] : ExamRepository::shortages($exam, [QuestionStatus::Published]);

        if ($exam === null || $exam->sections === [] || $shortages !== []) {
            Notice::flash('Simulasi belum bisa diterbitkan, karena soal terbitnya belum cukup.', true, $shortages);
            self::go([]);
        }

        ExamRepository::setStatus($id, ExamStatus::Published);
        AuditLog::record('exam_saved', 'exam', $id, ExamStatus::Published->value);
        Notice::flash("{$exam->title} sudah terbit dan bisa dikerjakan member.");
        self::go([]);
    }

    private static function list(): void
    {
        $packets = QuestionRepository::packets();
        $exams = ExamRepository::all();
        $canEdit = Capability::VerifyContent->allowed();
        ?>
        <h1 class="wp-heading-inline">Simulasi</h1>
        <?php if ($canEdit) : ?>
            <a class="page-title-action" href="<?php echo esc_url(Menu::url('rl-simulasi', ['tampil' => 'tambah'])); ?>">Tambah simulasi</a>
        <?php endif; ?>
        <hr class="wp-header-end">
        <?php Notice::show(); ?>
        <p>Simulasi draf bisa kamu coba sendiri memakai soal yang masih menunggu tinjauan. Member hanya melihat simulasi terbit, dan soalnya selalu dari yang sudah terbit.</p>
        <table class="widefat striped">
            <thead><tr><th>Judul</th><th>Isi</th><th>Terbuka untuk</th><th>Status</th><th>Kesiapan soal terbit</th><th></th></tr></thead>
            <tbody>
                <?php if ($exams === []) : ?>
                    <tr><td colspan="6">Belum ada simulasi.</td></tr>
                <?php endif; ?>
                <?php foreach ($exams as $exam) : ?>
                    <?php $shortages = ExamRepository::shortages($exam, [QuestionStatus::Published]); ?>
                    <tr>
                        <td><strong><?php echo esc_html($exam->title); ?></strong></td>
                        <td><?php echo esc_html("{$exam->question_total} soal, {$exam->duration_minutes} menit" . ($exam->packet !== '' ? ", {$exam->packet}" : '')); ?></td>
                        <td><?php echo esc_html((int) $exam->min_tier === Tier::Free->value ? ((int) $exam->free_questions > 0 ? "{$exam->free_questions} soal pertama gratis, sisanya member" : 'Semua member') : (Tier::from((int) $exam->min_tier) === Tier::Pro ? 'Hanya Pro' : 'Premium dan Pro')); ?></td>
                        <td><?php echo esc_html(ExamStatus::from($exam->status)->label()); ?></td>
                        <td>
                            <?php if ($exam->packet !== '' && ! in_array($exam->packet, $packets, true)) : ?>
                                Soalnya belum diimpor
                            <?php elseif ($shortages === []) : ?>
                                Cukup
                            <?php else : ?>
                                <?php echo implode('<br>', array_map(esc_html(...), $shortages)); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
                                <input type="hidden" name="rl_aksi" value="mulai_simulasi">
                                <input type="hidden" name="simulasi" value="<?php echo esc_attr($exam->id); ?>">
                                <?php wp_nonce_field('rl_mulai_simulasi', '_rl_nonce', false); ?>
                                <?php if ($canEdit) : ?>
                                    <a class="button" href="<?php echo esc_url(Menu::url('rl-simulasi', ['tampil' => 'ubah', 'id' => $exam->id])); ?>">Ubah</a>
                                <?php endif; ?>
                                <?php if ($canEdit && $shortages === [] && $exam->status === ExamStatus::Draft->value) : ?>
                                    <button class="button button-primary" form="rl-terbit-<?php echo esc_attr($exam->id); ?>">Terbitkan</button>
                                <?php endif; ?>
                                <button class="button"><?php echo $exam->status === ExamStatus::Published->value ? 'Kerjakan' : 'Coba draf'; ?></button>
                            </form>
                            <form id="rl-terbit-<?php echo esc_attr($exam->id); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="rl_exam_publish">
                                <input type="hidden" name="id" value="<?php echo esc_attr($exam->id); ?>">
                                <?php wp_nonce_field("rl_exam_publish_{$exam->id}", '_wpnonce', false); ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private static function form(?object $exam): void
    {
        if (! Capability::VerifyContent->allowed()) {
            wp_die('Kamu tidak punya izin untuk mengubah simulasi.', 403);
        }

        echo '<h1>' . esc_html($exam ? 'Ubah simulasi' : 'Tambah simulasi') . '</h1>';
        $old = Notice::show();
        $value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $exam->$key ?? $default);
        $time = static fn (string $key): string => isset($old[$key])
            ? (string) $old[$key]
            : (empty($exam->$key) ? '' : get_date_from_gmt($exam->$key, 'Y-m-d\TH:i'));
        $checked = static fn (string $key): bool => $old !== [] ? isset($old[$key]) : (bool) ($exam->$key ?? true);
        $sections = $old['sections'] ?? array_map(static fn (object $row): array => (array) $row, $exam->sections ?? []);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rl-form-soal">
            <input type="hidden" name="action" value="rl_exam_save">
            <input type="hidden" name="id" value="<?php echo esc_attr((string) ($exam->id ?? 0)); ?>">
            <?php wp_nonce_field('rl_exam_' . ($exam->id ?? 0)); ?>
            <div class="rl-baris">
                <p><label for="rl-title">Judul</label>
                    <input id="rl-title" name="title" type="text" required maxlength="190" value="<?php echo esc_attr($value('title')); ?>"></p>
                <p><label for="rl-term_id">Kategori ujian</label><?php self::categories('term_id', 'rl-term_id', (int) $value('term_id')); ?></p>
            </div>
            <p><label for="rl-description">Keterangan untuk member</label>
                <textarea id="rl-description" name="description" rows="3"><?php echo esc_textarea($value('description')); ?></textarea></p>
            <div class="rl-baris">
                <p><label for="rl-duration">Lama pengerjaan (menit)</label>
                    <input id="rl-duration" name="duration_minutes" type="number" min="1" max="600" required value="<?php echo esc_attr($value('duration_minutes')); ?>"></p>
                <p><label for="rl-year">Tahun acuan format</label>
                    <input id="rl-year" name="reference_year" type="number" min="2000" max="2100" value="<?php echo esc_attr($value('reference_year')); ?>"></p>
                <p><label for="rl-tier">Terbuka untuk</label>
                    <select id="rl-tier" name="min_tier">
                        <?php foreach ([[Tier::Free, 'Semua member'], [Tier::Premium, 'Premium dan Pro'], [Tier::Pro, 'Hanya Pro']] as [$tier, $label]) : ?>
                            <option value="<?php echo esc_attr((string) $tier->value); ?>"<?php selected((int) $value('min_tier'), $tier->value); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select></p>
                <p><label for="rl-free">Soal pertama yang gratis</label>
                    <input id="rl-free" name="free_questions" type="number" min="0" max="1800" value="<?php echo esc_attr($value('free_questions', '0')); ?>"></p>
                <p><label for="rl-packet">Paket soal (boleh kosong)</label>
                    <input id="rl-packet" name="packet" type="text" maxlength="64" list="rl-packets" placeholder="cpns-01" value="<?php echo esc_attr($value('packet')); ?>"></p>
                <datalist id="rl-packets">
                    <?php foreach (QuestionRepository::packets() as $packet) : ?>
                        <option value="<?php echo esc_attr($packet); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <p>Bila paket diisi, simulasi hanya memakai soal bertanda paket itu. Soal paket Premium tidak muncul di latihan gratis.</p>
            <p>Soal pertama yang gratis: isi 0 bila semua soal terbuka. Bila diisi, misalnya separuh jumlah soal, akun gratis berhenti di nomor itu dan sisanya hanya untuk member. Urutannya mengikuti urutan soal saat diimpor.</p>

            <h2>Subtes</h2>
            <p>Urutan di sini sama dengan urutan pada simulasi. Kosongkan jumlah soal untuk baris yang tidak dipakai.</p>
            <table class="widefat striped rl-subtes">
                <thead><tr><th>Subtes</th><th>Jumlah soal</th><th>Ambang nilai</th><th>Soal terbit</th></tr></thead>
                <tbody>
                    <?php for ($index = 0; $index < self::MAX_SECTIONS; ++$index) : ?>
                        <?php $section = $sections[$index] ?? []; ?>
                        <tr>
                            <td><?php self::categories("sections[{$index}][term_id]", "rl-subtes-{$index}", (int) ($section['term_id'] ?? 0)); ?></td>
                            <td><input name="sections[<?php echo esc_attr((string) $index); ?>][question_count]" type="number" min="0" max="300" aria-label="Jumlah soal" value="<?php echo esc_attr((string) ($section['question_count'] ?? '')); ?>"></td>
                            <td><input name="sections[<?php echo esc_attr((string) $index); ?>][passing_score]" type="number" min="0" max="2000" aria-label="Ambang nilai" value="<?php echo esc_attr((string) ($section['passing_score'] ?? '')); ?>"></td>
                            <td><?php echo empty($section['term_id']) ? '' : esc_html((string) ExamRepository::countQuestions((int) $section['term_id'], [QuestionStatus::Published], $value('packet'))); ?></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>

            <h2>Pengaturan</h2>
            <p><label><input type="checkbox" name="shuffle_questions" value="1"<?php checked($checked('shuffle_questions')); ?>> Acak urutan soal di dalam subtes</label><br>
                <label><input type="checkbox" name="shuffle_options" value="1"<?php checked($checked('shuffle_options')); ?>> Acak urutan pilihan jawaban</label></p>
            <p><label for="rl-penalty">Pengurang nilai untuk jawaban salah</label>
                <input id="rl-penalty" name="wrong_penalty" type="number" min="0" max="5" value="<?php echo esc_attr($value('wrong_penalty', '0')); ?>">
                <small>Isi 0 bila jawaban salah tidak mengurangi nilai. Contoh: isi 1 untuk aturan benar +4, salah -1, kosong 0.</small></p>
            <div class="rl-baris">
                <p><label for="rl-starts">Mulai dibuka (boleh kosong)</label>
                    <input id="rl-starts" name="starts_at" type="datetime-local" value="<?php echo esc_attr($time('starts_at')); ?>"></p>
                <p><label for="rl-ends">Ditutup (boleh kosong)</label>
                    <input id="rl-ends" name="ends_at" type="datetime-local" value="<?php echo esc_attr($time('ends_at')); ?>"></p>
                <p><label for="rl-status">Status</label>
                    <select id="rl-status" name="status">
                        <?php foreach (ExamStatus::cases() as $status) : ?>
                            <option value="<?php echo esc_attr($status->value); ?>"<?php selected($value('status', 'draft'), $status->value); ?>><?php echo esc_html($status->label()); ?></option>
                        <?php endforeach; ?>
                    </select></p>
            </div>
            <p>Waktu memakai zona <?php echo esc_html(wp_timezone_string()); ?>.</p>
            <p class="submit"><button class="button button-primary">Simpan simulasi</button>
                <a class="button" href="<?php echo esc_url(Menu::url('rl-simulasi')); ?>">Kembali</a></p>
        </form>
        <?php
    }

    private static function categories(string $name, string $id, int $selected): void
    {
        wp_dropdown_categories([
            'taxonomy' => CategoryTaxonomy::NAME,
            'name' => $name,
            'id' => $id,
            'hide_empty' => false,
            'hierarchical' => true,
            'selected' => $selected,
            'show_option_none' => 'Pilih',
            'option_none_value' => 0,
        ]);
    }

    /**
     * @param array<int, array<string, string>> $input
     * @return list<array{term_id: int, question_count: int, passing_score: int|null}>
     */
    private static function sections(array $input): array
    {
        $sections = [];

        foreach (array_slice($input, 0, self::MAX_SECTIONS) as $row) {
            $term = absint($row['term_id'] ?? 0);
            $count = min(300, absint($row['question_count'] ?? 0));

            if ($count > 0 && term_exists($term, CategoryTaxonomy::NAME)) {
                $passing = trim((string) ($row['passing_score'] ?? ''));
                $sections[] = ['term_id' => $term, 'question_count' => $count, 'passing_score' => $passing === '' ? null : min(2000, absint($passing))];
            }
        }

        return $sections;
    }

    private static function toUtc(string $local): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $local, wp_timezone());

        return $date ? $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:00') : null;
    }

    /** @param array<string, mixed> $query */
    private static function go(array $query): never
    {
        wp_safe_redirect(Menu::url('rl-simulasi', $query));
        exit;
    }
}
