<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Questions\ShortAnswer;
use RuangLulus\Core\Support\RateLimiter;
use WP_Error;
use WP_REST_Request;

/** Menilai simulasi singkat untuk siapa pun. Jawaban pengunjung tidak disimpan. */
final class QuickTryApi
{
    /** Longgar, karena satu sekolah bisa memakai satu alamat IP. */
    private const int MAX_PER_HOUR = 200;

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, '/coba/(?P<ujian>\d+)', [
                'methods' => 'POST',
                'callback' => self::grade(...),
                'permission_callback' => '__return_true',
                'args' => [
                    'jawaban' => [
                        'type' => 'array',
                        'required' => true,
                        'maxItems' => 200,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'soal' => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                                'opsi' => ['type' => 'integer', 'default' => 0],
                                'isian' => ['type' => 'string', 'maxLength' => ShortAnswer::MAX_LENGTH],
                            ],
                        ],
                    ],
                ],
            ]);
        });
    }

    /** @return array{nilai: list<array<string, mixed>>, soal: array<int, array<string, mixed>>}|WP_Error */
    private static function grade(WP_REST_Request $request): array|WP_Error
    {
        if (RateLimiter::hit('coba:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > self::MAX_PER_HOUR) {
            return new WP_Error('rl_limit', 'Terlalu banyak percobaan dari jaringan ini. Coba lagi satu jam lagi.', ['status' => 429]);
        }

        $exam = QuickTry::examFor((int) $request['ujian']);

        if ($exam === null) {
            return new WP_Error('rl_not_found', 'Simulasi singkat ini sedang tidak tersedia.', ['status' => 404]);
        }

        $answers = array_column($request['jawaban'], null, 'soal');
        $scores = [];
        $feedback = [];

        foreach (QuickTry::sections($exam) as $section) {
            $answered = $right = $points = $most = 0;

            foreach ($section['questions'] as $question) {
                $result = self::feedback($question, $answers[(int) $question->id] ?? []);
                $feedback[(int) $question->id] = $result;
                $answered += (int) ($result['dijawab'] !== null || $result['isian'] !== '');
                $right += (int) $result['benar'];
                $points += $result['skor'][$result['dijawab'] ?? 0] ?? 0;
                $most += $result['terbaik'];
            }

            $scores[] = [
                'nama' => $section['name'],
                'jumlah' => count($section['questions']),
                'dijawab' => $answered,
                'benar' => $right,
                'poin' => $points,
                'maksimal' => $most,
                'berbobot' => array_all($section['questions'], static fn (object $question): bool => $question->type === 'weighted'),
            ];
        }

        return ['nilai' => $scores, 'soal' => $feedback];
    }

    /**
     * Simulasi selesai sekali kumpul, jadi pembahasan semua soal dibuka. Pilihan yang bukan milik soalnya dianggap kosong.
     *
     * @param array{opsi?: int, isian?: string} $given
     * @return array<string, mixed>
     */
    private static function feedback(object $question, array $given): array
    {
        $isShort = $question->type === ShortAnswer::TYPE;
        $response = $isShort ? ShortAnswer::tidy($given['isian'] ?? '') : '';
        $option = $isShort ? ShortAnswer::match($response, $question->options) : (int) ($given['opsi'] ?? 0);
        $isValid = in_array($option, array_map(intval(...), array_column($question->options, 'id')), true);

        return AttemptApi::feedback($question, (object) ['option_id' => $isValid ? $option : null, 'response' => $response]);
    }
}
