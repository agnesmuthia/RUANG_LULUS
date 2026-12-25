<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Exams\StudyKind;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Learning\PracticeCatalog;
use RuangLulus\Core\Rewards\Avatar;
use RuangLulus\Core\Rewards\Badges;
use RuangLulus\Core\Rewards\Challenge;
use RuangLulus\Core\Rewards\Experience;
use RuangLulus\Core\Rewards\Leaderboard;
use RuangLulus\Core\Support\Time;

/** Halaman pencapaian (XP, tantangan, lencana, avatar) dan papan peringkat. */
final class RewardPages
{
    private const array ACTIONS = ['mulai_tantangan', 'pilih_avatar', 'ikut_papan', 'keluar_papan'];

    public static function register(): void
    {
        add_shortcode('rl_pencapaian', self::achievements(...));
        add_shortcode('rl_peringkat', self::leaderboard(...));
        // Setelah AccountForms, yang sudah memeriksa nonce dan mengalihkan pengunjung yang belum masuk.
        add_action('template_redirect', self::handle(...), 6);
    }

    /**
     * Ringkasan untuk dasbor.
     *
     * @return array{level: array<string, int>, streak: int, daily: array<string, mixed>|null, exam: \RuangLulus\Core\Catalog\Category|null}
     */
    public static function summary(int $userId): array
    {
        Experience::sync($userId);
        $exam = self::choice($userId)['exam'];

        return [
            'level' => Experience::level(Experience::total($userId)),
            'streak' => AnswerHistory::streak($userId),
            'daily' => $exam === null ? null : array_find(Challenge::for($userId, $exam), static fn (array $row): bool => $row['kind'] === StudyKind::Daily),
            'exam' => $exam,
        ];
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

        try {
            $url = match ($action) {
                'mulai_tantangan' => self::start($userId),
                'pilih_avatar' => self::avatar($userId),
                'ikut_papan' => self::join($userId),
                'keluar_papan' => self::leave($userId),
            };
            wp_safe_redirect($url);
            exit;
        } catch (ExamError $error) {
            FormState::fail(['' => $error->getMessage()]);
        }
    }

    private static function start(int $userId): string
    {
        $kind = StudyKind::tryFrom(sanitize_key(wp_unslash($_POST['tantangan'] ?? ''))) ?? throw new ExamError('Tantangan ini tidak ditemukan.');
        $exam = Catalog::examOf(absint($_POST['kategori'] ?? 0)) ?? throw new ExamError('Ujian ini tidak ditemukan.');

        return ExamForms::url('ujian', Challenge::start($userId, $kind, $exam));
    }

    private static function avatar(int $userId): string
    {
        Avatar::choose($userId, sanitize_key(wp_unslash($_POST['avatar'] ?? '')));

        return Pages::url('pencapaian') . '#avatar';
    }

    private static function join(int $userId): string
    {
        if (! Leaderboard::isOpen() || ! Leaderboard::canJoin($userId)) {
            throw new ExamError('Papan peringkat tidak tersedia untuk akun ini.');
        }

        Leaderboard::join($userId);

        return Pages::url('papan-peringkat');
    }

    private static function leave(int $userId): string
    {
        Leaderboard::leave($userId);

        return Pages::url('papan-peringkat');
    }

    /** Siswa baru tanpa target tetap bisa memilih ujian yang soalnya sudah terbit. */
    private static function choice(int $userId): array
    {
        $choice = LearningPages::choice($userId);

        if ($choice['exam'] !== null) {
            return $choice;
        }

        $exams = array_values(array_column(array_filter(array_column(PracticeCatalog::groups(), 'exam')), null, 'id'));
        $slug = sanitize_title(wp_unslash($_GET['ujian'] ?? ''));

        return ['exams' => $exams, 'exam' => array_find($exams, static fn (object $exam): bool => $exam->slug === $slug) ?? $exams[0] ?? null];
    }

    private static function achievements(): string
    {
        $userId = get_current_user_id();

        if ($userId === 0) {
            return '';
        }

        Experience::sync($userId);
        $choice = self::choice($userId);

        return View::render('pencapaian', $choice + [
            'level' => Experience::level(Experience::total($userId)),
            'week' => Experience::since($userId, Time::startOfWeek()),
            'streak' => AnswerHistory::streak($userId),
            'challenges' => $choice['exam'] === null ? [] : Challenge::for($userId, $choice['exam']),
            'badges' => Badges::progress($userId),
            'avatar' => Avatar::of($userId),
        ]);
    }

    private static function leaderboard(): string
    {
        $userId = get_current_user_id();

        if ($userId === 0) {
            return '';
        }

        Experience::sync($userId);
        $isPro = MembershipAccess::displayTier($userId) === Tier::Pro;
        $board = $isPro && ($_GET['papan'] ?? '') === 'pro' ? Tier::Pro : Tier::Free;

        return View::render('papan-peringkat', [
            'isOpen' => Leaderboard::isOpen(),
            'canJoin' => Leaderboard::canJoin($userId),
            'alias' => Leaderboard::alias($userId),
            'avatar' => Avatar::of($userId),
            'isPro' => $isPro,
            'board' => $board,
            'rows' => Leaderboard::isOpen() ? Leaderboard::week($board) : [],
            'userId' => $userId,
            'week' => Experience::since($userId, Time::startOfWeek()),
        ]);
    }
}
