<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Front\LearningPages;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use WP_Error;
use WP_REST_Request;

/** Halaman asisten dan alamat yang dipakai assets/asisten.js. */
final class AssistantApi
{
    public const int MAX_TOPIC = 500;
    public const int MIN_TEXT = 40;
    public const int MAX_TEXT = 8000;

    /** Pertanyaan umum untuk berlatih, bukan pertanyaan resmi dari penyelenggara beasiswa mana pun. */
    public const array INTERVIEW_QUESTIONS = [
        'Ceritakan tentang dirimu dan kenapa kamu memilih bidang studi ini.',
        'Kenapa kamu membutuhkan beasiswa ini, dan kenapa kamu layak menerimanya?',
        'Kenapa kamu memilih kampus dan program studi itu?',
        'Apa rencanamu setelah lulus, dan apa manfaatnya bagi masyarakat?',
        'Ceritakan kegagalan yang pernah kamu alami dan apa yang kamu lakukan setelahnya.',
        'Ceritakan pengalamanmu memimpin atau bekerja sama dalam tim yang sulit.',
        'Masalah apa di daerahmu yang ingin kamu bantu selesaikan, dan bagaimana caranya?',
        'Bagaimana kamu menghadapi tekanan belajar atau tinggal jauh dari keluarga?',
    ];

    public static function register(): void
    {
        add_shortcode('rl_asisten', self::page(...));
        add_action('wp_enqueue_scripts', self::script(...));
        add_action('rest_api_init', static fn () => register_rest_route(CatalogApi::NAMESPACE, '/asisten', [
            'methods' => 'POST',
            'callback' => self::answer(...),
            'permission_callback' => is_user_logged_in(...),
            'args' => [
                'bantuan' => ['type' => 'string', 'required' => true, 'enum' => array_column(AssistantTask::cases(), 'value')],
                'soal' => ['type' => 'integer', 'default' => 0, 'minimum' => 0],
                'versi' => ['type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000],
                'ujian' => ['type' => 'integer', 'default' => 0, 'minimum' => 0],
                'topik' => ['type' => 'string', 'default' => '', 'maxLength' => self::MAX_TOPIC],
                'tulisan' => ['type' => 'string', 'default' => '', 'maxLength' => self::MAX_TEXT],
            ],
        ]));
    }

    /** @return array<string, mixed>|WP_Error */
    private static function answer(WP_REST_Request $request): array|WP_Error
    {
        $userId = get_current_user_id();
        $task = AssistantTask::from($request['bantuan']);

        try {
            $reply = match (true) {
                $task->isAboutQuestion() => Assistant::aboutQuestion($userId, $task, $request['soal'], $request['versi']),
                $task === AssistantTask::Lessons => Assistant::recommend($userId, Catalog::examOf($request['ujian']) ?? throw new ExamError('Pilih ujiannya dulu.')),
                default => self::practice($userId, $task, trim($request['topik']), trim($request['tulisan'])),
            };
        } catch (ExamError $error) {
            return new WP_Error('rl_assistant', $error->getMessage(), ['status' => 409]);
        }

        return ['isi' => $reply->html, 'kunci' => $reply->key, 'lanjutan' => $reply->next, 'materi' => $reply->lessons, 'sisa' => UsageLog::leftToday($userId)];
    }

    private static function practice(int $userId, AssistantTask $task, string $topic, string $text): Reply
    {
        if ($task === AssistantTask::Interview && $topic === '') {
            throw new ExamError('Pilih pertanyaannya dulu.');
        }

        mb_strlen($text) >= self::MIN_TEXT || throw new ExamError('Tulis jawabanmu lebih lengkap, sedikitnya ' . self::MIN_TEXT . ' huruf.');

        return Assistant::practice($userId, $task, $topic, $text);
    }

    private static function page(): string
    {
        $userId = get_current_user_id();

        return $userId === 0 ? '' : View::render('asisten', LearningPages::choice($userId) + [
            'state' => match (true) {
                ! AssistantSettings::isAvailable() => 'tutup',
                ! Assistant::isOldEnough($userId) => 'usia',
                ! Assistant::hasAccess($userId) => 'paket',
                default => 'buka',
            },
            'minAge' => AssistantSettings::all()['min_age'],
            'left' => UsageLog::leftToday($userId),
            'tier' => Tier::Pro,
        ]);
    }

    private static function script(): void
    {
        if (! is_user_logged_in() || ! AssistantSettings::isAvailable() || ! array_any(['hasil', 'soal-tersimpan', 'asisten'], Pages::is(...))) {
            return;
        }

        wp_enqueue_script_module('rl-asisten', plugins_url('assets/asisten.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/asisten.js'));
        add_filter('script_module_data_rl-asisten', static fn (array $data): array => $data + [
            'api' => rest_url(CatalogApi::NAMESPACE . '/asisten'),
            'nonce' => wp_create_nonce('wp_rest'),
        ]);
    }
}
