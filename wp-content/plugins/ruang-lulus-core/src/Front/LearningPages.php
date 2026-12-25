<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Learning\Analytics;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Learning\LearningPath;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Learning\QuestionPool;
use RuangLulus\Core\Learning\ReportMail;
use RuangLulus\Core\Learning\StudyReport;
use RuangLulus\Core\Questions\QuestionRepository;
use WP_Error;
use WP_REST_Request;

/** Halaman perkembangan, jalur belajar, soal tersimpan, dan laporan. Tingkat langganan selalu diperiksa di sini, bukan di tampilan. */
final class LearningPages
{
    private const array ACTIONS = ['tes_awal', 'ulangi_tersimpan', 'perbaiki_salah', 'tandai_dibaca', 'putaran_baru', 'email_laporan'];

    private const int REPEAT_SIZE = 20;

    public static function register(): void
    {
        add_shortcode('rl_perkembangan', self::progress(...));
        add_shortcode('rl_jalur', self::path(...));
        add_shortcode('rl_tersimpan', self::bookmarks(...));
        add_shortcode('rl_laporan', self::report(...));
        // Setelah AccountForms, yang sudah memeriksa nonce dan mengalihkan pengunjung yang belum masuk.
        add_action('template_redirect', self::handle(...), 6);
        add_action('wp_enqueue_scripts', self::script(...));
        add_action('rest_api_init', static fn () => register_rest_route(CatalogApi::NAMESPACE, '/soal-tersimpan/(?P<id>\d+)', [
            'methods' => ['POST', 'DELETE'],
            'callback' => self::toggleBookmark(...),
            'permission_callback' => is_user_logged_in(...),
        ]));
    }

    public static function url(string $page, ?Category $exam = null): string
    {
        return add_query_arg($exam === null ? [] : ['ujian' => $exam->slug], Pages::url($page));
    }

    private static function handle(): void
    {
        $action = sanitize_key(wp_unslash($_POST['rl_aksi'] ?? ''));

        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ! in_array($action, self::ACTIONS, true) || ! is_user_logged_in()
            || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_rl_nonce'] ?? '')), "rl_{$action}")
        ) {
            return;
        }

        $userId = get_current_user_id();
        $exam = Catalog::examOf(absint($_POST['kategori'] ?? 0));

        try {
            if ($action === 'email_laporan') {
                self::requireTier(MembershipAccess::displayTier($userId), Tier::Pro);
                ReportMail::toggle($userId, isset($_POST['aktif']));
                self::go(self::url('laporan-belajar'));
            }

            $exam ?? throw new ExamError('Ujian ini tidak ditemukan.');
            self::requireTier(MembershipAccess::tierFor($userId, $exam->id), match ($action) {
                'ulangi_tersimpan' => Tier::Free,
                'perbaiki_salah' => Tier::Premium,
                default => Tier::Pro,
            });

            match ($action) {
                'ulangi_tersimpan' => self::open(self::repeat($userId, $exam, StudyKind::Saved, Bookmarks::ids($userId, $exam->id))),
                'perbaiki_salah' => self::open(self::repeat($userId, $exam, StudyKind::Mistakes, self::wrongIds($userId, $exam))),
                'tes_awal' => self::open(LearningPath::startPretest($userId, $exam->id)),
                'putaran_baru' => LearningPath::nextRound($userId, $exam),
                'tandai_dibaca' => self::markRead($userId, absint($_POST['bacaan'] ?? 0)),
            };
            self::go(self::url('jalur-belajar', $exam) . ($action === 'tandai_dibaca' ? '#fokus' : ''));
        } catch (ExamError $error) {
            FormState::fail(['' => $error->getMessage()]);
        }
    }

    private static function requireTier(Tier $tier, Tier $required): void
    {
        $tier->covers($required) || throw new ExamError("Fitur ini tersedia untuk {$required->label()}.");
    }

    private static function markRead(int $userId, int $postId): void
    {
        if (get_post_type($postId) === Article::NAME) {
            LearningPath::markRead($userId, $postId);
        }
    }

    /** @param list<int> $ids */
    private static function repeat(int $userId, Category $exam, StudyKind $kind, array $ids): int
    {
        return AttemptService::startSet($userId, $kind, $exam->id, self::REPEAT_SIZE, static fn (int $size): array
            // Soal di simulasi yang masih berjalan tidak ikut, supaya kuncinya tidak terbuka lebih dulu.
            => array_slice(array_map(static fn (object $row): int => (int) $row->id, QuestionPool::rows($userId, $exam->id, Bookmarks::revealed($userId, $ids))), 0, $size));
    }

    /** @return list<int> Soal yang jawaban terakhirnya belum tepat. */
    private static function wrongIds(int $userId, Category $exam): array
    {
        return array_column(array_filter(AnswerHistory::latest($userId, $exam->id), static fn (object $answer): bool => ! $answer->is_right), 'question_id');
    }

    /** @return array{saved: bool}|WP_Error */
    private static function toggleBookmark(WP_REST_Request $request): array|WP_Error
    {
        try {
            $isSaved = $request->get_method() === 'POST';
            $isSaved ? Bookmarks::save(get_current_user_id(), (int) $request['id']) : Bookmarks::remove(get_current_user_id(), (int) $request['id']);

            return ['saved' => $isSaved];
        } catch (ExamError $error) {
            return new WP_Error('rl_bookmark', $error->getMessage(), ['status' => 409]);
        }
    }

    /**
     * Ujian yang bisa dipilih: yang pernah dikerjakan, lalu target siswa yang sudah punya soal.
     *
     * @return array{exams: list<Category>, exam: Category|null}
     */
    private static function choice(int $userId): array
    {
        $ready = array_column(array_filter(array_column(PracticeCatalog::groups(), 'exam')), 'id');
        $targets = array_filter(Profile::targets($userId), static fn (Category $exam): bool => in_array($exam->id, $ready, true));
        $exams = array_values(array_column([...Analytics::exams($userId), ...$targets], null, 'id'));
        $slug = sanitize_title(wp_unslash($_GET['ujian'] ?? ''));

        return ['exams' => $exams, 'exam' => array_find($exams, static fn (Category $exam): bool => $exam->slug === $slug) ?? $exams[0] ?? null];
    }

    private static function progress(): string
    {
        $userId = get_current_user_id();
        $choice = self::choice($userId);
        $exam = $choice['exam'];
        $answers = $exam === null ? [] : AnswerHistory::latest($userId, $exam->id);
        $isPremium = $exam !== null && MembershipAccess::can($userId, $exam->id, Tier::Premium);
        $mastery = Analytics::mastery($answers);

        return $userId === 0 ? '' : View::render('perkembangan', $choice + [
            'answered' => count($answers),
            'percent' => AnswerHistory::percent($answers),
            'streak' => AnswerHistory::streak($userId),
            'days' => AnswerHistory::perDay($userId, 14),
            // Rincian member tidak pernah dikirim ke tampilan akun gratis.
            'mastery' => $isPremium ? $mastery : array_map(static fn (array $row): array => ['topics' => []] + $row, $mastery),
            'mistakes' => $isPremium ? Analytics::mistakes($answers) : [],
            'pace' => $isPremium ? Analytics::pace($userId, $exam->id) : null,
            'isPremium' => $isPremium,
            'practice' => $exam === null ? [] : self::practiceTerms($userId, $exam),
        ]);
    }

    /** @return list<int> Materi yang punya soal latihan untuk siswa ini. */
    private static function practiceTerms(int $userId, Category $exam): array
    {
        return array_values(array_unique(array_map(static fn (object $row): int => (int) $row->term_id, QuestionPool::rows($userId, $exam->id))));
    }

    private static function path(): string
    {
        $userId = get_current_user_id();
        $choice = self::choice($userId);
        $exam = $choice['exam'];

        return $userId === 0 ? '' : View::render('jalur', $choice + [
            'path' => $exam !== null && LearningPath::isOpen($userId, $exam->id) ? LearningPath::for($userId, $exam) : null,
        ]);
    }

    private static function bookmarks(): string
    {
        $userId = get_current_user_id();
        $ids = Bookmarks::ids($userId);
        $exams = [];

        foreach (QuestionRepository::findMany($ids) as $question) {
            $exam = Catalog::examOf((int) $question->term_id);
            $exam === null || $exams[$exam->id] ??= $exam;
        }

        $slug = sanitize_title(wp_unslash($_GET['ujian'] ?? ''));
        $exam = array_find($exams, static fn (Category $exam): bool => $exam->slug === $slug) ?? array_values($exams)[0] ?? null;
        $mine = $exam === null ? [] : Bookmarks::ids($userId, $exam->id);
        $pages = max(1, (int) ceil(count($mine) / Bookmarks::PER_PAGE));
        $page = max(1, min($pages, absint($_GET['hal'] ?? 1)));
        $shown = array_slice($mine, ($page - 1) * Bookmarks::PER_PAGE, Bookmarks::PER_PAGE);
        $questions = QuestionRepository::findMany($shown);

        return $userId === 0 ? '' : View::render('tersimpan', [
            'exams' => array_values($exams),
            'exam' => $exam,
            'questions' => array_values(array_filter(array_map(static fn (int $id): ?object => $questions[$id] ?? null, $shown))),
            'revealed' => Bookmarks::revealed($userId, $shown),
            'total' => count($ids),
            'page' => $page,
            'pages' => $pages,
            'isFull' => $exam !== null && FreePlan::showsExplanations(MembershipAccess::tierFor($userId, $exam->id)),
            'isPremium' => MembershipAccess::displayTier($userId) !== Tier::Free,
        ]);
    }

    private static function report(): string
    {
        $userId = get_current_user_id();
        $isPro = MembershipAccess::displayTier($userId) === Tier::Pro;
        $week = min(12, absint($_GET['pekan'] ?? 0));

        return $userId === 0 ? '' : View::render('laporan', [
            'report' => $isPro ? StudyReport::for($userId, StudyReport::weekStart($week)) : null,
            'week' => $week,
            'isMailed' => ReportMail::isOn($userId),
            'user' => wp_get_current_user(),
        ]);
    }

    private static function script(): void
    {
        if (! is_user_logged_in() || ! array_any(['ujian', 'hasil', 'soal-tersimpan', 'laporan-belajar'], Pages::is(...))) {
            return;
        }

        wp_enqueue_script_module('rl-belajar', plugins_url('assets/belajar.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/belajar.js'));
        add_filter('script_module_data_rl-belajar', static fn (array $data): array => $data + [
            'api' => rest_url(CatalogApi::NAMESPACE . '/soal-tersimpan/'),
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
    }

    private static function open(int $attemptId): never
    {
        self::go(ExamForms::url('ujian', $attemptId));
    }

    private static function go(string $url): never
    {
        wp_safe_redirect($url);
        exit;
    }
}
