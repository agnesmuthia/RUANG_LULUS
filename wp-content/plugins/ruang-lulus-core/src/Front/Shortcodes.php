<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Account\AccountForms;
use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Exams\AttemptRepository;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Questions\QuestionRepository;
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
        add_shortcode('rl_minta_soal', static fn (): string => View::render('minta-soal'));
        add_shortcode('rl_hasil', self::result(...));
    }

    private static function verification(): string
    {
        $purpose = ActivationToken::tryFrom(sanitize_key(wp_unslash($_GET['untuk'] ?? '')));
        $user = $purpose ? AccountForms::userFromToken($purpose) : null;

        return View::render('verifikasi', [
            'purpose' => $purpose,
            'user' => $user,
            'info' => sanitize_key(wp_unslash($_GET['info'] ?? '')),
            'token' => sanitize_text_field(wp_unslash($_GET['token'] ?? '')),
        ]);
    }

    /** @param int $termId Dipakai halaman kategori. Mengembalikan teks kosong bila kategorinya belum punya isi. */
    public static function exams(int $termId = 0): string
    {
        $userId = get_current_user_id();
        $exams = ExamRepository::open($termId > 0 ? QuestionRepository::termTree($termId) : []);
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
        ]);
    }

    private static function exam(): string
    {
        $attempt = ExamForms::current();

        return $attempt === null ? '' : View::render('ujian', [
            'attempt' => $attempt,
            'items' => AttemptRepository::items((int) $attempt->id),
        ]);
    }

    private static function result(): string
    {
        $attempt = ExamForms::current();

        if ($attempt === null) {
            return View::render('riwayat', ['attempts' => StudentStats::recentAttempts(get_current_user_id(), 50)]);
        }

        $tier = MembershipAccess::tierFor((int) $attempt->user_id, (int) $attempt->term_id);

        return View::render('hasil', [
            'attempt' => $attempt,
            'items' => AttemptRepository::items((int) $attempt->id),
            'scores' => AttemptRepository::sectionScores((int) $attempt->id),
            // Latihan sudah menampilkan pembahasan sejak awal, jadi tidak dikunci lagi di sini.
            'locked' => $attempt->exam_id === null || $attempt->is_preview ? [] : ExamRepository::lockedFor((int) $attempt->term_id, $tier),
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
