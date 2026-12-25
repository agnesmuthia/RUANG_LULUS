<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Contact\ContactForm;
use RuangLulus\Core\Questions\MarkedAnswer;
use RuangLulus\Core\Questions\QuestionHtml;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionType;
use RuangLulus\Core\Questions\ShortAnswer;
use WP_Error;
use WP_REST_Request;

/** Dipakai assets/ujian.js untuk menyimpan jawaban simulasi dan memeriksa jawaban latihan. */
final class AttemptApi
{
    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            $id = ['type' => 'integer', 'required' => true, 'minimum' => 1];
            $text = ['type' => 'string', 'maxLength' => ShortAnswer::MAX_LENGTH];

            register_rest_route(CatalogApi::NAMESPACE, '/ujian/(?P<id>\d+)/jawaban', [
                'methods' => 'POST',
                'callback' => self::save(...),
                'permission_callback' => is_user_logged_in(...),
                'args' => [
                    'jawaban' => [
                        'type' => 'array',
                        'required' => true,
                        'maxItems' => 500,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'soal' => $id,
                                'opsi' => ['type' => ['integer', 'null'], 'required' => true],
                                'ragu' => ['type' => 'boolean', 'required' => true],
                                'isian' => $text,
                            ],
                        ],
                    ],
                ],
            ]);
            register_rest_route(CatalogApi::NAMESPACE, '/ujian/(?P<id>\d+)/periksa', [
                'methods' => 'POST',
                'callback' => self::check(...),
                'permission_callback' => is_user_logged_in(...),
                'args' => ['soal' => $id, 'opsi' => ['type' => 'integer', 'default' => 0], 'isian' => $text + ['default' => '']],
            ]);
        });
    }

    /**
     * Pembahasan satu soal. Hanya dipanggil setelah jawabannya terkunci.
     *
     * @param object $answer Baris jawaban siswa.
     * @return array{skor: array<int, int>, terbaik: int, dijawab: int|null, benar: bool, berbobot: bool, bentuk: string, tanda: object|null, isian: string|null, kunci: string, pembahasan: string, tautan: string, sumber: string, lapor: string}
     */
    public static function feedback(object $question, object $answer): array
    {
        $chosen = $answer->option_id === null ? null : (int) $answer->option_id;
        $type = QuestionType::from($question->type);
        $scores = array_map(intval(...), array_column($question->options, 'weight', 'id'));
        $best = max($scores ?: [0]);

        return [
            'skor' => $scores,
            'terbaik' => $best,
            'dijawab' => $chosen,
            'benar' => $chosen !== null && ($scores[$chosen] ?? 0) === $best,
            'berbobot' => $type === QuestionType::Weighted,
            'bentuk' => $type->value,
            'tanda' => $type->hasMarks() ? (object) MarkedAnswer::read((string) $answer->response) : null,
            'isian' => $answer->response,
            'kunci' => $type === QuestionType::Short ? $question->options[0]->body ?? '' : '',
            'pembahasan' => QuestionHtml::display($question->explanation),
            'sumber' => $question->source_name,
            'tautan' => $question->source_url,
            'lapor' => ContactForm::reportUrl($question->code),
        ];
    }

    /** @return array{sisa: int|null}|WP_Error */
    private static function save(WP_REST_Request $request): array|WP_Error
    {
        return self::guard($request, static function (object $attempt) use ($request): array {
            AttemptService::save($attempt, $request['jawaban']);

            return ['sisa' => AttemptService::secondsLeft($attempt)];
        });
    }

    /** @return array<string, mixed>|WP_Error */
    private static function check(WP_REST_Request $request): array|WP_Error
    {
        return self::guard($request, static function (object $attempt) use ($request): array {
            AttemptService::check($attempt, $request['soal'], $request['opsi'], $request['isian']);
            // Dibaca ulang dari database: yang berlaku adalah jawaban pertama yang terkunci.
            $answer = AttemptRepository::answered((int) $attempt->id, $request['soal']);
            $question = QuestionRepository::findManyAt([$request['soal']], $attempt->started_at)[$request['soal']] ?? null;

            if ($answer === null || $question === null) {
                throw new ExamError('Jawaban ini tidak cocok dengan soalnya.');
            }

            $tier = MembershipAccess::tierFor((int) $attempt->user_id, (int) $attempt->term_id);

            return self::feedback($question, $answer) + ['kuota' => FreePlan::practiceLeft((int) $attempt->user_id, $tier)];
        });
    }

    /** @param callable(object): array<string, mixed> $task */
    private static function guard(WP_REST_Request $request, callable $task): array|WP_Error
    {
        $attempt = AttemptRepository::findOwned((int) $request['id'], get_current_user_id());

        if ($attempt === null) {
            return new WP_Error('rl_not_found', 'Sesi ini tidak ditemukan.', ['status' => 404]);
        }

        try {
            return $task($attempt);
        } catch (ExamError $error) {
            return new WP_Error('rl_exam', $error->getMessage(), ['status' => 409]);
        }
    }
}
