<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Learning\Bookmarks;
use RuangLulus\Core\Questions\QuestionRepository;

/** Memeriksa hak akses, menyiapkan bahan, lalu meminta jawaban. Semua aturan ada di server. */
final class Assistant
{
    /** Jumlah versi "contoh serupa" untuk satu soal. Setelah itu versi yang sama dipakai lagi tanpa biaya. */
    private const int VARIANTS = 5;

    public static function isOldEnough(int $userId): bool
    {
        return Capability::ManageSettings->allowed()
            || (Registration::age((string) get_user_meta($userId, 'rl_birth_date', true)) ?? 0) >= AssistantSettings::all()['min_age'];
    }

    /** Untuk menampilkan tombolnya. Haknya diperiksa lagi saat pertanyaan dikirim. */
    public static function canAskAbout(object $question): bool
    {
        $userId = get_current_user_id();

        return $userId > 0 && AssistantSettings::isAvailable() && self::isReadable($question)
            && self::isOldEnough($userId) && self::hasAccess($userId, (int) $question->term_id);
    }

    public static function hasAccess(int $userId, int $termId = 0): bool
    {
        return Capability::ManageSettings->allowed()
            || ($termId === 0 ? MembershipAccess::displayTier($userId) === Tier::Pro : MembershipAccess::can($userId, $termId, Tier::Pro));
    }

    public static function aboutQuestion(int $userId, AssistantTask $task, int $questionId, int $variant = 1): Reply
    {
        self::requireOpen($userId);
        $question = QuestionRepository::findMany([$questionId])[$questionId] ?? null;

        // Kunci soal di sesi yang masih berjalan tidak boleh bocor lewat asisten.
        if ($question === null || Bookmarks::revealed($userId, [$questionId]) === []) {
            throw new ExamError('Selesaikan dulu sesi yang memuat soal ini.');
        }

        self::hasAccess($userId, (int) $question->term_id) || throw new ExamError('Asisten belajar tersedia untuk Pro.');
        self::isReadable($question) || throw new ExamError('Asisten belum bisa membaca soal bergambar atau bersuara.');

        $prompt = match ($task) {
            AssistantTask::Mistake => Prompts::mistake($question, Prompts::lastAnswer($userId, $questionId) ?? throw new ExamError('Kamu belum menjawab soal ini.')),
            AssistantTask::Similar => Prompts::similar($question, max(0, $variant - 1) % self::VARIANTS + 1),
            default => Prompts::explain($question),
        };

        return self::ask($userId, $task, $prompt, $questionId, Prompts::lessonsFor([(int) $question->term_id => 0.0], (int) $question->term_id, 3));
    }

    public static function recommend(int $userId, Category $exam): Reply
    {
        self::requireOpen($userId);
        self::hasAccess($userId, $exam->id) || throw new ExamError('Asisten belajar tersedia untuk Pro.');
        [$prompt, $lessons] = Prompts::recommendation($userId, $exam);

        return self::ask($userId, AssistantTask::Lessons, $prompt, 0, $lessons);
    }

    public static function practice(int $userId, AssistantTask $task, string $topic, string $text): Reply
    {
        self::requireOpen($userId);
        self::hasAccess($userId) || throw new ExamError('Asisten belajar tersedia untuk Pro.');
        $name = (string) get_userdata($userId)->display_name;

        return self::ask($userId, $task, Prompts::practice($task, Prompts::withoutContacts($topic, $name), Prompts::withoutContacts($text, $name)));
    }

    /** Soal bergambar atau bersuara dilewati, karena yang dikirim ke model hanya teks. */
    private static function isReadable(object $question): bool
    {
        return ! $question->image_id && ! ($question->audio_id ?? null)
            && ! str_contains($question->body, '<img') && ! array_any($question->options, static fn (object $option): bool => (bool) $option->image_id);
    }

    private static function requireOpen(int $userId): void
    {
        AssistantSettings::isAvailable() || throw new ExamError('Asisten belajar belum dibuka.');
        self::isOldEnough($userId) || throw new ExamError('Asisten belajar tersedia untuk usia ' . AssistantSettings::all()['min_age'] . ' tahun ke atas.');
    }

    /** @param array<int, \WP_Post> $lessons Materi yang boleh ditautkan, dengan nomor tulisan sebagai kuncinya. */
    private static function ask(int $userId, AssistantTask $task, string $prompt, int $questionId = 0, array $lessons = []): Reply
    {
        $system = $task->instructions();
        // Bila soal, pembahasan, model, atau petunjuknya berubah, hash ikut berubah dan jawabannya dibuat baru.
        $hash = hash('sha256', implode("\n", [AssistantSettings::all()['provider'], AssistantSettings::all()['model'], $system, $prompt]));
        $text = $task->isReusable() ? UsageLog::savedAnswer($hash) : null;

        if ($text === null) {
            $useId = UsageLog::reserve($userId, $task, $questionId, ModelGateway::maxCost($system, $prompt));
            $text = ModelGateway::answer($system, $prompt, $useId);
            $task->isReusable() && UsageLog::saveAnswer($hash, $text);
        }

        return Reply::from($text, $task, $lessons);
    }
}
