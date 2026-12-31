<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\AccountForms;
use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Account\GuardianConsents;
use RuangLulus\Core\Account\RecoveryEmail;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Exams\JobExams;
use RuangLulus\Core\Exams\QuickTry;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Rewards\Badges;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Support\Settings;

/** Menghubungkan shortcode di halaman WordPress dengan file di folder templates/. */
final class Shortcodes
{
    public static function register(): void
    {
        add_shortcode('rl_daftar', static fn (): string
            => View::render(Registration::isOpen() ? 'daftar' : 'daftar-tutup'));
        add_shortcode('rl_masuk', static fn (): string => View::render('masuk'));
        add_shortcode('rl_verifikasi', self::verification(...));
        add_shortcode('rl_dasbor', self::dashboard(...));
        add_shortcode('rl_profil', self::profile(...));
        add_shortcode('rl_simulasi', static fn (): string => self::exams());
        add_shortcode('rl_ujian', self::exam(...));
        add_shortcode('rl_materi', self::lessons(...));
        add_shortcode('rl_kontak', static fn (): string => View::render('kontak'));
        add_shortcode('rl_hasil', self::result(...));
    }

    private static function verification(): string
    {
        $purpose = ActivationToken::tryFrom(sanitize_key(wp_unslash($_GET['untuk'] ?? '')));
        $user = $purpose ? AccountForms::userFromToken($purpose) : null;

        $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));
        $info = sanitize_key(wp_unslash($_GET['info'] ?? ''));
        $account = absint($_GET['akun'] ?? 0);

        // Tautan wali yang dibuka lagi setelah disetujui bukan tautan rusak.
        if (! $user && $info === '' && $purpose === ActivationToken::Guardian && $purpose->isValid($account, $token) && GuardianConsents::isApproved($account)) {
            $info = 'sudah-setuju';
        }

        $newEmail = ($_GET['untuk'] ?? '') === 'email-baru' ? RecoveryEmail::pending($account, $token) : null;

        return View::render('verifikasi', [
            'newEmail' => $newEmail,
            'account' => $account,
            'purpose' => $purpose,
            'user' => $user,
            'info' => $info,
            'token' => $token,
        ]);
    }

    /** @param int $termId Dipakai halaman kategori. Mengembalikan teks kosong bila kategorinya belum punya isi. */
    public static function exams(int $termId = 0): string
    {
        $userId = get_current_user_id();
        $jobs = JobExams::termIds();

        if (in_array($termId, $jobs, true)) {
            return self::jobExams($termId, $userId);
        }

        $exams = ExamRepository::open($termId > 0 ? QuestionRepository::termTree($termId) : [], withDrafts: true);
        // Paket SKB punya tempat sendiri di halaman mata pelajarannya.
        $exams = array_values(array_filter($exams, static fn (object $exam): bool => ! in_array((int) $exam->term_id, $jobs, true)));

        if (! Capability::ManageQuestions->allowed()) {
            // Pengunjung melihat paket terbit. Paket member yang masih draf ikut tampil sebagai "Segera hadir" bila ujiannya sudah dibuka.
            $openTerms = array_column(array_filter($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Published->value), 'term_id');
            $exams = array_values(array_filter($exams, static fn (object $exam): bool => $exam->status === ExamStatus::Published->value
                || ($exam->packet !== '' && (int) $exam->min_tier > Tier::Free->value && in_array($exam->term_id, $openTerms, true))));
        }

        $practice = PracticeCatalog::groups($termId, $userId);

        if ($termId > 0 && $exams === [] && $practice === []) {
            return '';
        }

        AttemptService::finishOverdue($userId);

        return View::render('simulasi', [
            'exams' => $exams,
            'practice' => $practice,
            'running' => $userId > 0 ? AttemptRepository::running($userId) : [],
            'userId' => $userId,
            'termId' => $termId,
            'quickTry' => $termId > 0 ? self::quickTry($termId) : '',
            'jobSubjects' => array_values(array_filter(JobExams::subjects(), static fn (Category $subject): bool
                => $termId === 0 || in_array($termId, array_column(Catalog::ancestorsOf($subject), 'id'), true))),
        ]);
    }

    private static function jobExams(int $termId, int $userId): string
    {
        $category = Catalog::find($termId);
        $exams = $category === null ? [] : JobExams::of($category, Capability::ManageQuestions->allowed());

        if ($exams === []) {
            return '';
        }

        AttemptService::finishOverdue($userId);
        $ids = array_column($exams, 'id');

        return View::render('paket-jabatan', [
            'category' => $category,
            'exams' => $exams,
            'running' => $userId > 0 ? array_values(array_filter(AttemptRepository::running($userId), static fn (object $attempt): bool => in_array($attempt->exam_id, $ids, true))) : [],
            'userId' => $userId,
        ]);
    }

    private static function quickTry(int $termId): string
    {
        $exam = QuickTry::examFor($termId);

        if ($exam === null) {
            return '';
        }

        $sections = QuickTry::sections($exam);

        if ($sections !== []) {
            wp_enqueue_script_module(
                'rl-coba',
                plugins_url('assets/coba.js', RL_CORE_FILE),
                [ExamForms::explanationModule(), ExamForms::answerModule(), ExamForms::audioModule()],
                (string) filemtime(RL_CORE_DIR . '/assets/coba.js'),
            );
        }

        return View::render('coba', ['exam' => $exam, 'sections' => $sections]);
    }

    private static function lessons(): string
    {
        $exams = Lessons::exams();
        $slug = sanitize_title(wp_unslash($_GET['ujian'] ?? ''));
        $current = array_find($exams, static fn (Category $exam): bool => $exam->slug === $slug);
        // Tanpa pilihan, yang tampil adalah ujian pertama yang sudah punya materi.
        $current ??= array_find($exams, Lessons::exist(...)) ?? $exams[0] ?? null;
        $fields = $current === null ? [] : Lessons::outline($current);
        $wanted = sanitize_title(wp_unslash($_GET['bidang'] ?? ''));

        return View::render('materi', [
            'exams' => $exams,
            'current' => $current,
            'fields' => $fields,
            // Tanpa pilihan, yang terbuka adalah bidang pertama yang sudah punya materi.
            'active' => array_find($fields, static fn (array $item): bool => $item['category']->slug === $wanted)
                ?? array_find($fields, static fn (array $item): bool => $item['lessons'] !== []) ?? $fields[0] ?? null,
        ]);
    }

    private static function exam(): string
    {
        $attempt = ExamForms::current();

        if ($attempt === null) {
            return '';
        }

        $items = AttemptRepository::items((int) $attempt->id);
        $open = $attempt->open_count === null ? count($items) : (int) $attempt->open_count;

        // Soal yang terkunci tidak pernah sampai ke template, jadi isinya tidak ikut tercetak di halaman.
        return View::render('ujian', [
            'attempt' => $attempt,
            'items' => array_slice($items, 0, $open),
            'lockedCount' => count($items) - $open,
        ]);
    }

    private static function result(): string
    {
        $attempt = ExamForms::current();

        if ($attempt === null) {
            return View::render('riwayat', ['attempts' => StudentStats::recentAttempts(get_current_user_id(), 50)]);
        }

        $tier = MembershipAccess::tierFor((int) $attempt->user_id, (int) $attempt->term_id);

        Experience::sync((int) $attempt->user_id);

        return View::render('hasil', [
            'points' => Experience::ofAttempt((int) $attempt->id),
            'badges' => Badges::openedBy($attempt),
            'attempt' => $attempt,
            'items' => AttemptRepository::items((int) $attempt->id),
            'scores' => AttemptRepository::sectionScores((int) $attempt->id),
            // Latihan sudah menampilkan pembahasan sejak awal, jadi tidak dikunci lagi di sini.
            'locked' => $attempt->exam_id === null || $attempt->is_preview ? [] : ExamRepository::nextLockedFor((int) $attempt->term_id, $tier, array_column($attempt->snapshot['sections'], 'term_id')),
            'isFull' => $attempt->exam_id === null || FreePlan::showsExplanations($tier),
        ]);
    }

    private static function dashboard(): string
    {
        $user = wp_get_current_user();

        if (! $user->exists()) {
            return '';
        }

        return View::render('dasbor', [
            'rewards' => RewardPages::summary($user->ID),
            'avatar' => Avatar::of($user->ID),
            'user' => $user,
            'tier' => MembershipAccess::displayTier($user->ID),
            'targets' => Profile::targets($user->ID),
            'goal' => Profile::dailyGoal($user->ID),
            'today' => StudentStats::answeredToday($user->ID),
            'totals' => StudentStats::totals($user->ID),
            'attempts' => StudentStats::recentAttempts($user->ID),
            'examScores' => StudentStats::recentAttempts($user->ID, examsOnly: true),
            'running' => AttemptRepository::running($user->ID),
            'weakest' => StudentStats::weakestTopic($user->ID),
            'tryouts' => StudentStats::upcomingTryouts(),
            'announcement' => Settings::get('announcement'),
            'access' => $access = Entitlements::activeFor($user->ID),
            'ended' => $access === [] ? Entitlements::lastEndedFor($user->ID) : null,
        ]);
    }

    private static function profile(): string
    {
        $user = wp_get_current_user();

        if (! $user->exists()) {
            return '';
        }

        return View::render('profil', [
            'user' => $user,
            'targets' => Profile::targets($user->ID),
            'goal' => Profile::dailyGoal($user->ID),
            'saved' => ($_GET['info'] ?? '') === 'tersimpan',
        ]);
    }
}
