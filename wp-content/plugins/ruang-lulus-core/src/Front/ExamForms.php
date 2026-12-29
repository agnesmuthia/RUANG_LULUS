<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Questions\Level;

/** Tombol mulai dan selesai, serta perpindahan antara halaman ujian dan hasil. */
final class ExamForms
{
    public static function register(): void
    {
        // Setelah AccountForms, yang sudah memeriksa nonce dan mengalihkan pengunjung yang belum masuk.
        add_action('template_redirect', self::handle(...), 6);
        add_action('wp_enqueue_scripts', self::script(...));
    }

    public static function url(string $page, int $attemptId): string
    {
        return add_query_arg('sesi', $attemptId, Pages::url($page));
    }

    /** Sesi yang sedang dibuka, hanya bila milik pengguna ini. */
    public static function current(): ?object
    {
        return AttemptRepository::findOwned(absint($_REQUEST['sesi'] ?? 0), get_current_user_id());
    }

    private static function handle(): void
    {
        $action = sanitize_key(wp_unslash($_POST['rl_aksi'] ?? ''));

        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && in_array($action, ['mulai_simulasi', 'mulai_latihan', 'selesai'], true)
            && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_rl_nonce'] ?? '')), "rl_{$action}")
        ) {
            is_user_logged_in() || self::go(Pages::url('masuk'));

            try {
                match ($action) {
                    'mulai_simulasi' => self::go(self::url('ujian', AttemptService::startExam(
                        get_current_user_id(),
                        absint($_POST['simulasi'] ?? 0),
                    ))),
                    'mulai_latihan' => self::go(self::url('ujian', AttemptService::startPractice(
                        get_current_user_id(),
                        absint($_POST['materi'] ?? 0),
                        Level::tryFrom(sanitize_key(wp_unslash($_POST['level'] ?? ''))),
                    ))),
                    'selesai' => self::finish(),
                };
            } catch (ExamError $error) {
                FormState::fail(['' => $error->getMessage()]);
            }
        }

        if (Pages::is('ujian')) {
            AttemptService::finishOverdue(get_current_user_id());
            $attempt = self::current();
            $attempt === null || AttemptService::unlock($attempt);

            if ($attempt === null) {
                self::go(Pages::url('simulasi'));
            }

            if ($attempt->status !== 'running') {
                self::go(self::url('hasil', (int) $attempt->id));
            }
        }

        if (Pages::is('hasil') && (self::current()->status ?? '') === 'running') {
            self::go(self::url('ujian', (int) self::current()->id));
        }
    }

    private static function finish(): void
    {
        $attempt = self::current() ?? throw new ExamError('Sesi ini tidak ditemukan.');

        // Formulir ikut membawa semua jawaban, jadi simulasi tetap bisa dikirim tanpa JavaScript.
        if ($attempt->exam_id !== null && $attempt->status === 'running') {
            $chosen = array_map(absint(...), (array) ($_POST['jawaban'] ?? []));
            $written = array_filter((array) wp_unslash($_POST['isian'] ?? []), is_string(...));
            // Pilihan ganda kompleks dan benar/salah dikirim per bagian: tanda[soal][pilihan] = 0 atau 1.
            foreach (array_filter((array) ($_POST['tanda'] ?? []), is_array(...)) as $questionId => $marks) {
                $written[$questionId] = implode(',', array_map(static fn (int|string $option, mixed $mark): string => absint($option) . ':' . absint($mark), array_keys($marks), $marks));
            }

            $doubtful = (array) ($_POST['ragu'] ?? []);
            $answers = [];

            foreach (array_unique([...array_keys($chosen), ...array_keys($written), ...array_keys($doubtful)]) as $questionId) {
                $answers[] = [
                    'soal' => absint($questionId),
                    'opsi' => $chosen[$questionId] ?? null,
                    'ragu' => isset($doubtful[$questionId]),
                    'isian' => $written[$questionId] ?? null,
                ];
            }

            try {
                AttemptService::save($attempt, $answers);
            } catch (ExamError) {
                // Waktu sudah habis: yang dinilai adalah jawaban yang sempat tersimpan.
            }
        }

        AttemptService::finish((int) $attempt->id);
        self::go(self::url('hasil', (int) $attempt->id));
    }

    private static function script(): void
    {
        $attempt = Pages::is('ujian') ? self::current() : null;

        if ($attempt === null) {
            return;
        }

        wp_enqueue_script_module(
            'rl-ujian',
            plugins_url('assets/ujian.js', RL_CORE_FILE),
            [self::explanationModule(), self::answerModule(), self::audioModule()],
            (string) filemtime(RL_CORE_DIR . '/assets/ujian.js'),
        );
        add_filter('script_module_data_rl-ujian', static fn (array $data): array => $data + [
            'sesi' => (int) $attempt->id,
            'api' => rest_url("ruang-lulus/v1/ujian/{$attempt->id}/"),
            'nonce' => wp_create_nonce('wp_rest'),
            'sisa' => AttemptService::secondsLeft($attempt),
            'latihan' => $attempt->exam_id === null,
        ]);
    }

    /** Modul bersama untuk menampilkan kunci dan pembahasan. */
    public static function explanationModule(): string
    {
        wp_register_script_module(
            'rl-pembahasan',
            plugins_url('assets/pembahasan.js', RL_CORE_FILE),
            [],
            (string) filemtime(RL_CORE_DIR . '/assets/pembahasan.js'),
        );

        return 'rl-pembahasan';
    }

    /** Modul bersama untuk membaca dan mengisi jawaban setiap bentuk soal. */
    public static function answerModule(): string
    {
        wp_register_script_module(
            'rl-jawaban',
            plugins_url('assets/jawaban.js', RL_CORE_FILE),
            [],
            (string) filemtime(RL_CORE_DIR . '/assets/jawaban.js'),
        );

        return 'rl-jawaban';
    }

    /** Modul bersama supaya rekaman yang dipakai beberapa soal tidak terputus saat pindah soal. */
    public static function audioModule(): string
    {
        wp_register_script_module(
            'rl-rekaman',
            plugins_url('assets/rekaman.js', RL_CORE_FILE),
            [],
            (string) filemtime(RL_CORE_DIR . '/assets/rekaman.js'),
        );

        return 'rl-rekaman';
    }

    private static function go(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }
}
